<?php

namespace App\Services;

class IssueServiceToken
{
    public function __construct(
        private readonly JwtSigner $signer,
        private JwtKeyIdGenerator  $keyIdGenerator
    ){}

    public function issue(string $targetService): string
    {
        $now = time();

        $payload = [
            'sub' => config('jwt.service_token_sub'),
            'aud' => $targetService,
            'iat' => $now,
            'exp' => $now + config('jwt.service_token_exp_time'),
        ];

        return $this->signer->sign($payload, $this->keyIdGenerator->generate());

    }
}
