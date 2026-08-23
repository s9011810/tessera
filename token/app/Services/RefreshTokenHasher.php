<?php

namespace App\Services;

class RefreshTokenHasher
{
    public function hash(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }
}
