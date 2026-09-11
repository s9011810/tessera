<?php

namespace App\Services;

use App\Models\RefreshToken;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

class IssueRefreshToken
{
    public function __construct(private readonly RefreshTokenHasher $hasher) {}

    /**
     * 首次登入：發出全新 refresh token，並建立一條新的 rotation 鏈（family）。
     *
     * @return array{raw_token: string, family_id: string}
     */
    public function issueForNewFamily(int $userId): array
    {
        return $this->createToken($userId, (string) Str::uuid(), now());
    }

    /**
     * Rotation 換發：延續既有 family，原封不動繼承 family_created_at。
     *
     * @param  int  $userId  使用者 ID
     * @param  string  $familyId  既有的 rotation 鏈識別碼
     * @param  Carbon  $familyCreatedAt  既有 family 的建立時間
     * @return array{raw_token: string, family_id: string}
     */
    public function issueForRotation(int $userId, string $familyId, CarbonInterface $familyCreatedAt): array
    {
        return $this->createToken($userId, $familyId, $familyCreatedAt);
    }

    /**
     * 共用的建立邏輯，不對外公開。
     */
    private function createToken(int $userId, string $familyId, CarbonInterface $familyCreatedAt): array
    {
        $rawToken = bin2hex(random_bytes(32));

        $token = RefreshToken::create([
            'user_id' => $userId,
            'token_hash' => $this->hasher->hash($rawToken),
            'family_id' => $familyId,
            'expires_at' => now()->addDays(config('refresh_token.expires_in_days')),
        ]);

        $token->family_created_at = $familyCreatedAt;
        $token->save();

        return [
            'raw_token' => $rawToken,
            'family_id' => $familyId,
        ];
    }
}
