<?php

namespace App\Enums;

enum AccountStatus: string
{
    // 帳號狀態
    case Active = 'active'; // 正常
    case Locked = 'locked'; // 後台手動鎖定
    case Disabled = 'disabled'; // 後台停用
}
