<?php

namespace App\Services;


class JwtKeyIdGenerator
{
    public function generate(): string
    {
        $publicKeyPem = file_get_contents(storage_path('keys/public.pem'));
        return substr(hash('sha256', $publicKeyPem), 0, 16);
    }
}
