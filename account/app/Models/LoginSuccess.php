<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $ip_address IP位址
 * @property Carbon $logged_at 登入成功時間
 * @property-read User $user
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginSuccess newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginSuccess newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginSuccess query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginSuccess whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginSuccess whereIpAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginSuccess whereLoggedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LoginSuccess whereUserId($value)
 *
 * @mixin \Eloquent
 */
class LoginSuccess extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'ip_address',
        'logged_at',
    ];

    protected $casts = [
        'logged_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
