<?php

namespace App\Listeners;

use App\Events\PasswordChanged;
use App\Services\PasswordChangedPublisher;

class PublishPasswordChangedListener
{
    public function __construct(private PasswordChangedPublisher $publisher) {}

    public function handle(PasswordChanged $event): void
    {
        $this->publisher->publish($event->userId);
    }
}
