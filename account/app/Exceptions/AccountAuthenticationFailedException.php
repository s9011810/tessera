<?php

namespace App\Exceptions;

use App\Http\Controllers\AccountController;
use App\Services\AuthenticateAccount;
use Exception;

/**
 * 帳號密碼驗證失敗（帳號不存在或密碼錯誤）。
 *
 * 由 {@see AuthenticateAccount} 拋出，於
 * {@see AccountController::authenticate()} 與
 * AccountLockedException 一併攔截並統一回應 401，避免帳號枚舉。
 */
class AccountAuthenticationFailedException extends Exception
{
    //
}
