<?php

namespace App\Models;

use App\Enums\LoginFailureReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $account 使用者帳號
 * @property string $ip_address IP位址
 * @property LoginFailureReason|null $failure_reason 錯誤原因 1=帳號不存在 2=密碼錯誤 3=帳號被鎖定 4=帳號停用 5=帳號維度超限 6=IP維度超限
 * @property Carbon $attempted_at 嘗試登入時間
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginFailure newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginFailure newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginFailure query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginFailure whereAccount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginFailure whereAttemptedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginFailure whereFailureReason($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginFailure whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginFailure whereIpAddress($value)
 *
 * @mixin \Eloquent
 */
class LoginFailure extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'account',
        'ip_address',
        'failure_reason',
        'attempted_at',
    ];

    protected $casts = [
        'failure_reason' => LoginFailureReason::class,
        'attempted_at' => 'datetime',
    ];
}
