<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Firebase\JWT\JWK;
use Illuminate\Support\Facades\Http;

class JwtVerifier
{
    public function verify(string $token): object
    {
        $jwks = $this->fetchJwks();

        return JWT::decode($token, JWK::parseKeySet($jwks));
    }

    private function fetchJwks(): array
    {
        $response = Http::get(config('jwt.jwks_url'));

        return $response->json();
    }
}
