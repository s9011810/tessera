<?php

namespace App\Exceptions;

use App\Http\Controllers\TokenController;
use App\Services\AuthenticateAndIssueTokens;

/**
 * account 服務回應帳密錯誤（401）。
 *
 * 由 {@see AuthenticateAndIssueTokens} 拋出，於
 * {@see TokenController::login()} 攔截並回應 401。
 */
class AccountAuthenticationFailedException extends PermanentException
{
    //
}
