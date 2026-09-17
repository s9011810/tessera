<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RefreshToken extends Model
{
    protected $fillable = [
        'user_id',
        'token_hash',
        'family_id',
        'expires_at',
    ];

    protected $casts = [
        'revoked' => 'boolean',
        'revoked_at' => 'datetime',
        'expires_at' => 'datetime',
        'family_created_at' => 'datetime',
    ];

    public function isFamilyCapExpired(): bool
    {
        return $this->family_created_at->addDays(config('refresh_token.family_cap_expires_in_days'))->isPast();
    }

    public function scopeByTokenHash($query, string $tokenHash)
    {
        return $query->where('token_hash', $tokenHash);
    }

    public function scopeByFamilyId($query, string $familyId)
    {
        return $query->where('family_id', $familyId);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function scopeRevokedBefore($query, $cutoff)
    {
        return $query->where('revoked', true)
            ->where('revoked_at', '<', $cutoff);
    }

    public function scopeOrphanedBefore($query, $cutoff)
    {
        return $query->where('revoked', false)
            ->where('expires_at', '<', $cutoff);
    }

    public function scopeEligibleForPruning($query, $cutoff)
    {
        return $query->where(function ($q) use ($cutoff) {
            $q->revokedBefore($cutoff)->orWhere(fn ($q2) => $q2->orphanedBefore($cutoff));
        });
    }
}
