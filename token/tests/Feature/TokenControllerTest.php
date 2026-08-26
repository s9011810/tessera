<?php

namespace Tests\Feature;

use App\Models\RefreshToken;
use App\Services\IssueRefreshToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TokenControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_with_valid_token_returns_200(): void
    {
        $issued = app(IssueRefreshToken::class)->issue(1);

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
}
