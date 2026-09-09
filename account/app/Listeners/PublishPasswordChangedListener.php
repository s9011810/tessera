<?php

namespace App\Listeners;

use App\Events\PasswordChanged;
use App\Services\PasswordChangedPublisher;

class PublishPasswordChangedListener
{
    public function __construct(private PasswordChangedPublisher $publisher) {}

    /**
     * 監聽 PasswordChanged 事件，委派給 PasswordChangedPublisher 執行實際發布。
     *
     * @param PasswordChanged $event 密碼變更事件，攜帶被變更密碼的使用者 ID
     *
     * @return void
     */
    public function handle(PasswordChanged $event): void
    {
        $this->publisher->publish($event->userId);
    }
}
