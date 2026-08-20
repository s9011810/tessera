<?php

namespace App\Services;

use Firebase\JWT\JWT;

class JwtSigner
{
    public function sign(array $payload, string $kid): string
    {
        $privateKey = file_get_contents(storage_path('keys/private.pem'));

        return JWT::encode($payload, $privateKey, config('jwt.algorithm'), $kid);
    }
}
