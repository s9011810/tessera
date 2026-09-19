<?php

namespace App\Exceptions;

use App\Http\Controllers\TokenController;
use App\Services\RefreshAccessToken;
use Exception;

/**
 * 偵測到已撤銷的 refresh token 被重複使用（token 竊用）。
 *
 * 由 {@see RefreshAccessToken} 拋出：已撤銷的 token 被重用，
 * 且超過寬限期或整條 family 已無有效 token。於
 * {@see TokenController::refresh()} 與
 * InvalidRefreshTokenException 一併攔截並統一回應 401，不透露細節。
 */
class TokenReuseDetectedException extends Exception
{
    //
}
