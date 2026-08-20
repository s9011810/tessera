<?php

namespace App\Services;

use App\Exceptions\InvalidServiceTokenException;

class VerifyServiceToken
{
    public function __construct(private readonly JwtVerifier $verifier)
    {
    }

    /**
     * @throws InvalidServiceTokenException
     */
    public function verify(string $serviceToken): void
    {
        $decoded = $this->verifier->verify($serviceToken);

        if (!$this->isSubLegalService($decoded->sub)) {
            throw new InvalidServiceTokenException();
        }
        if (!$this->isAudForSelf($decoded->aud)) {
            throw new InvalidServiceTokenException();
        }
    }

    private function isSubLegalService(string $sub): bool
    {
        return $sub === config('jwt.expected_service_token_sub');
    }

    private function isAudForSelf(string $aud): bool
    {
        return $aud === config('jwt.expected_service_token_aud');
    }
}
