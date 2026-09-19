<?php

namespace App\Events;

use App\Listeners\PublishPasswordChangedListener;
use App\Services\ChangePassword;

/**
 * 使用者密碼變更完成後觸發。
 *
 * 由 {@see ChangePassword::change()} 於密碼寫入後 dispatch，
 * 交由 {@see PublishPasswordChangedListener} 監聽，
 * 發布到 RabbitMQ 通知 token 服務撤銷該使用者所有 refresh token（全裝置登出）。
 */
class PasswordChanged
{
    public function __construct(public readonly int $userId) {}
}
