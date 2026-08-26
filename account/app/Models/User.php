<?php

namespace App\Models;

use App\Enums\AccountStatus;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * @property int $id
 * @property string $account
 * @property-read string $password_hash
 * @property AccountStatus $status
 * @property Carbon|null $password_changed_at
 * @property Carbon|null $locked_until
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property mixed|string $password
 *
 * @method static Builder<static>|User byAccount(string $account)
 * @method static Builder<static>|User newModelQuery()
 * @method static Builder<static>|User newQuery()
 * @method static Builder<static>|User query()
 * @method static Builder<static>|User whereAccount($value)
 * @method static Builder<static>|User whereCreatedAt($value)
 * @method static Builder<static>|User whereId($value)
 * @method static Builder<static>|User whereLockedUntil($value)
 * @method static Builder<static>|User wherePasswordChangedAt($value)
 * @method static Builder<static>|User wherePasswordHash($value)
 * @method static Builder<static>|User whereStatus($value)
 * @method static Builder<static>|User whereUpdatedAt($value)
 *
 * @mixin Eloquent
 */
class User extends Model
{
    protected $fillable = [
        'account',
        'password',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected $casts = [
        'status' => AccountStatus::class,
        'password_changed_at' => 'datetime',
        'locked_until' => 'datetime',
    ];

    /**
     * 驗證明文密碼是否與已儲存的雜湊值相符
     *
     * @param  string  $rawPassword  使用者輸入的明文密碼
     * @return bool 密碼是否正確
     */
    public function comparePassword(string $rawPassword): bool
    {
        return Hash::check($rawPassword, $this->password_hash);
    }

    /**
     * 依帳號名稱篩選
     *
     * @noinspection PhpUnused 透過 Eloquent scope 前綴轉換被呼叫（User::byAccount()），非直接呼叫，PHPStorm 靜態分析偵測不到
     *
     * @param  string  $account  帳號名稱
     */
    public function scopeByAccount(Builder $query, string $account): Builder
    {
        return $query->where('account', $account);
    }

    /**
     * 密碼虛擬屬性：賦值時自動雜湊後寫入 password_hash 欄位
     */
    protected function password(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => ['password_hash' => Hash::make($value, [
                'rounds' => config('security.bcrypt_cost'),
            ])],
        );
    }
}
