<?php

namespace App\Services;

use App\Models\RefreshToken;
use Illuminate\Support\Str;

class IssueRefreshToken
{
    public function __construct(private RefreshTokenHasher $hasher) {}

    public function issue(int $userId, ?string $familyId = null): array
    {
        $familyId = $familyId ?? (string) Str::uuid();
        $rawToken = bin2hex(random_bytes(32));

        RefreshToken::create([
            'user_id' => $userId,
            'token_hash' => $this->hasher->generate($rawToken),
            'family_id' => $familyId,
            'expires_at' => now()->addDays(config('refresh_token.expires_in_days')),
        ]);

        return [
            'raw_token' => $rawToken,
            'family_id' => $familyId,
        ];
    }
}
