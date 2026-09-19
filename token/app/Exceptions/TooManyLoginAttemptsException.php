<?php

namespace App\Exceptions;

use App\Http\Controllers\TokenController;
use App\Services\AuthenticateAndIssueTokens;

/**
 * account 服務回應登入嘗試次數過多（429）。
 *
 * 由 {@see AuthenticateAndIssueTokens} 拋出，於
 * {@see TokenController::login()} 攔截並回應 429。
 */
class TooManyLoginAttemptsException extends TransientException
{
    //
}
