<?php

namespace App\Exceptions;

use App\Http\Controllers\AccountController;
use App\Services\AccountStatusChecker;
use Exception;

/**
 * 帳號已被鎖定或停用。
 *
 * 由 {@see AccountStatusChecker} 拋出（帳號狀態為 Locked/Disabled，
 * 或 locked_until 仍在未來），於
 * {@see AccountController::authenticate()} 與
 * AccountAuthenticationFailedException 一併攔截並統一回應 401，避免帳號枚舉。
 */
class AccountLockedException extends Exception
{
    //
}
