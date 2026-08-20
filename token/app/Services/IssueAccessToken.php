<?php

namespace App\Services;

class IssueAccessToken
{
    public function __construct(
        private JwtSigner $signer,
        private JwtKeyIdGenerator $keyIdGenerator
    ) {}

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
