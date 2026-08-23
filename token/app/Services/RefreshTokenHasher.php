<?php

namespace App\Services;

class RefreshTokenHasher
{
    public function generate(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }
}
