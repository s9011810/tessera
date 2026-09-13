<?php

namespace Tests\Feature;

use App\Models\RefreshToken;
use App\Services\IssueRefreshToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TokenControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_with_valid_token_returns_200(): void
    {
        $issued = app(IssueRefreshToken::class)->issueForNewFamily(1);

        $response = $this->postJson('/api/token/refresh', [
            'refresh_token' => $issued['raw_token'],
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['access_token', 'refresh_token']);
    }

    public function test_refresh_with_invalid_token_returns_401_with_empty_body(): void
    {
        $response = $this->postJson('/api/token/refresh', [
            'refresh_token' => 'non-existent-token',
        ]);

        $response->assertStatus(401)
            ->assertExactJson([]);
    }

    public function test_refresh_without_token_returns_422(): void
    {
        $response = $this->postJson('/api/token/refresh', []);

        $response->assertStatus(422);
    }

    public function test_refresh_without_token_returns_validation_error_structure(): void
    {
        $response = $this->postJson('/api/token/refresh', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['refresh_token']);
    }

    public function test_login_with_valid_token_returns_200(): void
    {
        Http::fake([
            'account:8000/api/account/authenticate' => Http::response(['user_id' => 1], 200),
        ]);

        $response = $this->postJson('/api/token', [
            'account' => 'test',
            'password' => 'password',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['access_token', 'refresh_token']);

        $this->assertDatabaseHas('refresh_tokens', [
            'user_id' => 1,
        ]);

        $record = RefreshToken::where('user_id', 1)->first();
        $this->assertNotNull($record->family_created_at);
    }

    public function test_login_with_invalid_token_returns_401_with_empty_body(): void
    {
        Http::fake([
            'account:8000/api/account/authenticate' => Http::response([], 401),
        ]);

        $response = $this->postJson('/api/token', [
            'account' => 'test',
            'password' => 'password',
        ]);

        $response->assertStatus(401);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_login_returns_429_when_too_many_attempts(): void
    {
        Http::fake([
            'account:8000/api/account/authenticate' => Http::response([], 429),
        ]);

        $response = $this->postJson('/api/token', [
            'account' => 'test',
            'password' => 'password',
        ]);

        $response->assertStatus(429);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_login_returns_503_when_failed(): void
    {
        Http::fake([
            'account:8000/api/account/authenticate' => fn () => throw new ConnectionException('Connection timed out'),
        ]);

        $response = $this->postJson('/api/token', [
            'account' => 'test',
            'password' => 'password',
        ]);
        $response->assertStatus(503);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_login_route_has_throttle_middleware(): void
    {
        $route = collect(Route::getRoutes())->first(
            fn ($r) => $r->uri() === 'api/token' && in_array('POST', $r->methods())
        );

        $this->assertNotNull($route);
        $this->assertContains('throttle:login', $route->gatherMiddleware());
    }

    public function test_login_returns_429_after_exceeding_rate_limit(): void
    {
        Http::fake([
            'account:8000/api/account/authenticate' => Http::response(['user_id' => 1], 200),
        ]);

        for ($i = 0; $i < 30; $i++) {
            $response = $this->postJson('/api/token', [
                'account' => 'test',
                'password' => 'password',
            ]);

            $response->assertStatus(200);
        }

        $response = $this->postJson('/api/token', [
            'account' => 'test',
            'password' => 'password',
        ]);

        $response->assertStatus(429);
    }
}
