<?php

namespace App\Models;

use App\Console\Commands\PruneExpiredRefreshTokens;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id 對應 account 服務的 users.id，跨庫不設 FK
 * @property string $token_hash SHA-256 雜湊值，十六進位編碼，不存明碼
 * @property string $family_id rotation 鏈的識別碼，登入時產生，同一條鏈共用
 * @property Carbon $family_created_at 該 rotation 鏈的建立時間，用於 family 存活上限判斷
 * @property bool $revoked
 * @property Carbon|null $revoked_at 撤銷時間，用於寬限期判斷
 * @property Carbon $expires_at refresh token 本身的過期時間
 */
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

    /**
     * 判斷此 rotation 鏈是否已超過 family 存活上限（refresh_token.family_cap_expires_in_days）。
     */
    public function isFamilyCapExpired(): bool
    {
        return $this->family_created_at->addDays(config('refresh_token.family_cap_expires_in_days'))->isPast();
    }

    /**
     * 依 token_hash 查找 refresh token。
     */
    public function scopeByTokenHash($query, string $tokenHash)
    {
        return $query->where('token_hash', $tokenHash);
    }

    /**
     * 依 family_id 查找同一條 rotation 鏈的所有 refresh token。
     */
    public function scopeByFamilyId($query, string $familyId)
    {
        return $query->where('family_id', $familyId);
    }

    /**
     * 判斷此 refresh token 本身是否已過期。
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * 篩選已撤銷、且撤銷時間早於 $cutoff 的 refresh token。
     */
    public function scopeRevokedBefore($query, $cutoff)
    {
        return $query->where('revoked', true)
            ->where('revoked_at', '<', $cutoff);
    }

    /**
     * 篩選未撤銷、但已過期時間早於 $cutoff 的孤兒 refresh token
     * （未被 rotation 撤銷，但自身已過期超過保留期）。
     */
    public function scopeOrphanedBefore($query, $cutoff)
    {
        return $query->where('revoked', false)
            ->where('expires_at', '<', $cutoff);
    }

    /**
     * 篩選可被清除的 refresh token：符合 revokedBefore 或 orphanedBefore 任一條件。
     *
     * 由 {@see PruneExpiredRefreshTokens} 用於每日清除排程。
     */
    public function scopeEligibleForPruning($query, $cutoff)
    {
        return $query->where(function ($q) use ($cutoff) {
            $q->revokedBefore($cutoff)->orWhere(fn ($q2) => $q2->orphanedBefore($cutoff));
        });
    }
}
