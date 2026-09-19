<?php

namespace App\Exceptions;

use App\Http\Controllers\TokenController;
use App\Services\RefreshAccessToken;
use Exception;

/**
 * refresh token 無效：找不到對應紀錄、token 已過期，或 family 已達存活上限。
 *
 * 由 {@see RefreshAccessToken} 拋出，於
 * {@see TokenController::refresh()} 與
 * TokenReuseDetectedException 一併攔截並統一回應 401，不透露細節。
 */
class InvalidRefreshTokenException extends Exception
{
    //
}
