<?php

namespace App\Enums;

use App\Models\LoginFailure;
use App\Support\LoginEventRecorder;

/**
 * 登入失敗原因，記錄於 {@see LoginFailure} 的 failure_reason 欄位，
 * 由 {@see LoginEventRecorder} 寫入。
 */
enum LoginFailureReason: int
{
    // 登入錯誤原因
    case AccountNotFound = 1; // 帳號不存在
    case WrongPassword = 2; // 密碼錯誤
    case AccountLocked = 3; // 帳號被鎖定
    case AccountDisabled = 4; // 帳號停用
    case RateLimitedAccount = 5; // 帳號維度超限
    case RateLimitedIp = 6; // IP維度超限
}
