<?php

namespace App\Exceptions;

use App\Http\Controllers\AccountController;
use App\Services\AuthenticateAccount;
use Exception;

/**
 * 帳號或 IP 短時間內登入嘗試次數過多，觸發 rate limit。
 *
 * 由 {@see AuthenticateAccount} 拋出，於
 * {@see AccountController::authenticate()} 攔截並回應 429。
 */
class TooManyLoginAttemptsException extends Exception
{
    //
}
