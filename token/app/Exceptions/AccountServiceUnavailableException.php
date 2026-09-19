<?php

namespace App\Exceptions;

use App\Http\Controllers\TokenController;
use App\Services\AuthenticateAndIssueTokens;

/**
 * account 服務逾時或連線失敗。
 *
 * 由 {@see AuthenticateAndIssueTokens} 拋出，於
 * {@see TokenController::login()} 攔截並回應 503。
 */
class AccountServiceUnavailableException extends TransientException
{
    //
}
