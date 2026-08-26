<?php

namespace App\Events;

class PasswordChanged
{
    public function __construct(public readonly int $userId) {}
}
