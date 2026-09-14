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

        try {
            $service->refresh($rawTokenA);

            $this->fail('Expected TokenReuseDetectedException to be thrown, but refresh() succeeded');

        } catch (TokenReuseDetectedException $e) {
            $this->assertDatabaseMissing('refresh_tokens', [
                'family_id' => $familyId,
                'revoked' => false,
            ]);
        }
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

    public function test_family_cap_expired_revokes_entire_family(): void
    {
        $rawToken = 'cap-test-token';
        $familyId = (string) Str::uuid();
        $familyCreatedAt = now();
        $capDays = config('refresh_token.family_cap_expires_in_days');

        $record = RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawToken),
            'family_id' => $familyId,
            'expires_at' => now()->addDays($capDays + 1), // 確保 travelTo 之後這顆 token 自己還沒過期，才能真正測到 family cap 這一關
        ]);
        $record->family_created_at = $familyCreatedAt;
        $record->save();

        try {
            $this->travelTo($familyCreatedAt->copy()->addDays($capDays)->addSecond());

            $service = app(RefreshAccessToken::class);

            $service->refresh($rawToken);

            $this->fail('Expected InvalidRefreshTokenException to be thrown, but refresh() succeeded');

        } catch (InvalidRefreshTokenException $e) {
            $this->assertDatabaseMissing('refresh_tokens', [
                'family_id' => $familyId,
                'revoked' => false,
            ]);
        }
    }

    public function test_refresh_extends_expiry_by_sliding_window(): void
    {
        $rawToken = 'sliding-window-token';
        $familyId = (string) Str::uuid();
        $expiresInDays = config('refresh_token.expires_in_days');

        $record = RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawToken),
            'family_id' => $familyId,
            'expires_at' => now()->addDays($expiresInDays),
        ]);
        $record->family_created_at = now();
        $record->save();

        // 跳到未來幾天，模擬使用者過了一段時間才來換發（但還沒過期、也還沒達 family cap）
        $rotationTime = now()->addDays(3);
        $this->travelTo($rotationTime);

        $service = app(RefreshAccessToken::class);
        $service->refresh($rawToken);

        $newRecord = RefreshToken::where('family_id', $familyId)
            ->where('revoked', false)
            ->first();

        $this->assertNotNull($newRecord);

        $expectedExpiry = $rotationTime->copy()->addDays($expiresInDays);

        // 允許幾秒誤差，避免測試執行耗時造成的微小時間差導致誤判失敗
        $this->assertEqualsWithDelta(
            $expectedExpiry->timestamp,
            $newRecord->expires_at->timestamp,
            5,
            'New token expiry should be rotation time + expires_in_days, not the original creation time + expires_in_days.'
        );

        // 反向驗證：新到期時間不該只是延續舊 token 原本的到期時間點
        $this->assertNotEquals(
            $record->expires_at->timestamp,
            $newRecord->expires_at->timestamp
        );
    }

    public function test_family_survives_past_original_expiry_with_repeated_rotation(): void
    {
        $rawToken = 'repeated-rotation-token';
        $familyId = (string) Str::uuid();
        $expiresInDays = config('refresh_token.expires_in_days');
        $capDays = config('refresh_token.family_cap_expires_in_days');
        $familyCreatedAt = now();

        $record = RefreshToken::create([
            'user_id' => 1,
            'token_hash' => hash('sha256', $rawToken),
            'family_id' => $familyId,
            'expires_at' => now()->addDays($expiresInDays),
        ]);
        $record->family_created_at = $familyCreatedAt;
        $record->save();

        $service = app(RefreshAccessToken::class);
        $currentRawToken = $rawToken;

        // 模擬使用者每隔（expires_in_days - 1）天就換發一次，連續跳過好幾輪，
        // 累積經過的總天數會超過單顆 token 的 expires_in_days，
        // 但因為每次都在到期前換發，family 應該能一路存活到接近 cap 上限。
        $rotationIntervalDays = $expiresInDays - 1;
        $rotations = (int) ceil(($expiresInDays + 1) / $rotationIntervalDays);

        $this->assertLessThan(
            $capDays,
            $rotations * $rotationIntervalDays,
            'Test setup invalid: rotations would exceed family cap — adjust config or rotation math.'
        );

        for ($i = 0; $i < $rotations; $i++) {
            $this->travelTo(now()->addDays($rotationIntervalDays));

            $result = $service->refresh($currentRawToken);

            $newRecord = RefreshToken::where('family_id', $familyId)
                ->where('revoked', false)
                ->first();

            $this->assertNotNull(
                $newRecord,
                "Family should still be alive after rotation #{$i}, but no active token was found."
            );

            $currentRawToken = $result['refresh_token'];
        }

        // 累積經過的總天數，確認確實已經超過單顆 token 的 expires_in_days
        $totalDaysElapsed = $familyCreatedAt->diffInDays(now());
        $this->assertGreaterThan($expiresInDays, $totalDaysElapsed);

        // family 應該仍然存活（還沒觸及 cap，因為 $rotations 刻意抓在 capDays 之前收手）
        $this->assertDatabaseHas('refresh_tokens', [
            'family_id' => $familyId,
            'revoked' => false,
        ]);
    }
}
