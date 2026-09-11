<?php

namespace Tests\Feature;

use App\Exceptions\InvalidRefreshTokenException;
use App\Exceptions\TokenReuseDetectedException;
use App\Models\RefreshToken;
use App\Services\RefreshAccessToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class RefreshAccessTokenTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_throws_when_token_not_found(): void
    {
        $service = app(RefreshAccessToken::class);

        $this->expectException(InvalidRefreshTokenException::class);

        $service->refresh('non-existent-raw-token');
    }

    public function test_throws_when_token_is_expired(): void
    {
        $rawToken = 'expired-raw-token';

        RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawToken),
            'family_id' => (string) Str::uuid(),
            'expires_at' => now()->subDay(),
        ]);

        $service = app(RefreshAccessToken::class);

        $this->expectException(InvalidRefreshTokenException::class);

        $service->refresh($rawToken);
    }

    public function test_happy_path_rotates_token(): void
    {
        $rawToken = 'valid-raw-token';
        $familyId = (string) Str::uuid();

        $record = RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawToken),
            'family_id' => $familyId,
            'expires_at' => now()->addDays(7),
        ]);
        $record->family_created_at = now();
        $record->save();

        $service = app(RefreshAccessToken::class);

        $result = $service->refresh($rawToken);

        $this->assertArrayHasKey('access_token', $result);
        $this->assertArrayHasKey('refresh_token', $result);
        $this->assertNotNull($result['refresh_token']);

        $this->assertDatabaseHas('refresh_tokens', [
            'token_hash' => hash('sha256', $rawToken),
            'revoked' => true,
        ]);

        $this->assertDatabaseHas('refresh_tokens', [
            'family_id' => $familyId,
            'revoked' => false,
        ]);
    }

    public function test_replay_within_grace_period_when_family_has_valid_token(): void
    {
        $rawTokenA = 'raw-token-a';
        $rawTokenB = 'raw-token-b';
        $familyId = (string) Str::uuid();

        $recordA = RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawTokenA),
            'family_id' => $familyId,
            'expires_at' => now()->addDays(7),
        ]);
        $recordA->revoked = true;
        $recordA->revoked_at = now()->subSeconds(5);
        $recordA->save();

        RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawTokenB),
            'family_id' => $familyId,
            'expires_at' => now()->addDays(7),
        ]);

        $service = app(RefreshAccessToken::class);

        $result = $service->refresh($rawTokenA);

        $this->assertArrayHasKey('access_token', $result);
        $this->assertNull($result['refresh_token']);
    }

    public function test_reuse_within_grace_period_but_family_fully_revoked_throws(): void
    {
        $rawToken = 'raw-token-only';
        $familyId = (string) Str::uuid();

        $record = RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawToken),
            'family_id' => $familyId,
            'expires_at' => now()->addDays(7),
        ]);
        $record->revoked = true;
        $record->revoked_at = now()->subSeconds(5);
        $record->save();

        $service = app(RefreshAccessToken::class);

        $this->expectException(TokenReuseDetectedException::class);

        $service->refresh($rawToken);
    }

    public function test_reuse_beyond_grace_period_revokes_entire_family(): void
    {
        $rawTokenA = 'raw-token-a2';
        $rawTokenB = 'raw-token-b2';
        $familyId = (string) Str::uuid();

        $recordA = RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawTokenA),
            'family_id' => $familyId,
            'expires_at' => now()->addDays(7),
        ]);
        $recordA->revoked = true;
        $recordA->revoked_at = now()->subSeconds(11);
        $recordA->save();

        RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawTokenB),
            'family_id' => $familyId,
            'expires_at' => now()->addDays(7),
        ]);

        $service = app(RefreshAccessToken::class);

        $this->expectException(TokenReuseDetectedException::class);

        $service->refresh($rawTokenA);

        $this->assertDatabaseMissing('refresh_tokens', [
            'family_id' => $familyId,
            'revoked' => false,
        ]);
    }

    public function test_grace_period_boundary_value_is_still_within_grace(): void
    {
        $rawTokenA = 'raw-token-boundary';
        $rawTokenB = 'raw-token-boundary-sibling';
        $familyId = (string) Str::uuid();

        $graceSeconds = config('refresh_token.reuse_grace_period_seconds');

        $recordA = RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawTokenA),
            'family_id' => $familyId,
            'expires_at' => now()->addDays(7),
        ]);
        $recordA->revoked = true;
        // 提前 1 秒撤銷，確保就算測試執行有些微延遲，也還在寬限期內
        $recordA->revoked_at = now()->subSeconds($graceSeconds - 1);
        $recordA->save();

        RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawTokenB),
            'family_id' => $familyId,
            'expires_at' => now()->addDays(7),
        ]);

        $service = app(RefreshAccessToken::class);

        $result = $service->refresh($rawTokenA);

        $this->assertArrayHasKey('access_token', $result);
    }
}
