<?php

namespace App\Services;

class IssueAccessToken
{
    public function __construct(
        private JwtSigner $signer,
        private JwtKeyIdGenerator $keyIdGenerator
    ) {}

    /**
     * 簽發使用者的 access token（RS256）。
     *
     * payload 只放使用者 ID（轉為字串），不放入任何額外的使用者資訊；
     * kid 由 JwtKeyIdGenerator 動態算出，確保與 JWKS 端點回傳的值一致。
     *
     * @param int $userId 使用者 ID
     *
     * @return string 簽發後的 JWT access token 字串
     */
    public function issue(int $userId): string
    {
        $now = time();
        $payload = [
            'sub' => (string) $userId,
            'iat' => $now,
            'exp' => $now + config('jwt.exp_time'),
        ];

        return $this->signer->sign($payload, $this->keyIdGenerator->generate());
    }
}
