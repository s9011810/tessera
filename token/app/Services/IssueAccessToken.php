<?php

namespace App\Services;

use Firebase\JWT\JWT;

class IssueAccessToken
{
    /**
     * 簽發使用者的 access token（RS256 簽章，短效期）。
     *
     * Payload 內容：
     * - sub：使用者 ID（轉為字串，對應 JWT 規格要求）
     * - iat：簽發時間戳記
     * - exp：過期時間戳記（簽發時間 + 設定的存活秒數）
     *
     * @param int $userId 使用者 ID
     *
     * @return string 簽發後的 JWT access token 字串
     */
    public function issue(int $userId): string
    {
        $privateKey = file_get_contents(storage_path('keys/private.pem'));
        $now = time();

        $payload = [
            'sub' => (string) $userId,
            'iat' => $now,
            'exp' => $now + config('jwt.jwt.exp_time'),
        ];

        return JWT::encode($payload, $privateKey, config('jwt.jwt.algorithm'), config('jwt.jwt.key_id'));
    }
}
