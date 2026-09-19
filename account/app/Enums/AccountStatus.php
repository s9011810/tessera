<?php

namespace App\Enums;

use App\Services\AccountStatusChecker;

/**
 * 帳號狀態，對應 users.status 欄位。
 *
 * 由 {@see AccountStatusChecker} 檢查：Locked/Disabled
 * 皆視為無法登入，拋出 AccountLockedException。
 */
enum AccountStatus: string
{
    // 帳號狀態
    case Active = 'active'; // 正常
    case Locked = 'locked'; // 後台手動鎖定
    case Disabled = 'disabled'; // 後台停用
}
