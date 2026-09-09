<?php

namespace App\Services;

use App\Models\RefreshToken;
use Illuminate\Support\Str;

class IssueRefreshToken
{
    public function __construct(private readonly RefreshTokenHasher $hasher) {}

    /**
     * 產生並儲存一組新的 refresh token（雜湊值），回傳明碼與 family_id。
     *
     * 若未傳入 family_id，視為首次登入，產生一個新的 family_id 作為
     * rotation 鏈的識別碼；若傳入既有 family_id（換發時使用），沿用
     * 同一條鏈，不重新產生。
     *
     * @param int $userId 使用者 ID
     * @param string|null $familyId 既有的 rotation 鏈識別碼；null 代表首次登入，會自動產生新的
     *
     * @return array{raw_token: string, family_id: string} 明碼 raw token 與所屬的 family_id
     */
    public function issue(int $userId, ?string $familyId = null): array
    {
        $familyId = $familyId ?? (string) Str::uuid();
        $rawToken = bin2hex(random_bytes(32));

        RefreshToken::create([
            'user_id' => $userId,
            'token_hash' => $this->hasher->hash($rawToken),
            'family_id' => $familyId,
            'expires_at' => now()->addDays(config('refresh_token.expires_in_days')),
        ]);

        return [
            'raw_token' => $rawToken,
            'family_id' => $familyId,
        ];
    }
}
