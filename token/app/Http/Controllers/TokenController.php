<?php

namespace App\Http\Controllers;

use App\Exceptions\AccountAuthenticationFailedException;
use App\Exceptions\AccountServiceUnavailableException;
use App\Exceptions\InvalidRefreshTokenException;
use App\Exceptions\TokenReuseDetectedException;
use App\Exceptions\TooManyLoginAttemptsException;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RefreshTokenRequest;
use App\Services\AuthenticateAndIssueTokens;
use App\Services\RefreshAccessToken;
use Illuminate\Http\JsonResponse;

class TokenController extends Controller
{
    /**
     * 換發 access token & refresh token（rotation）。
     *
     * @param  RefreshTokenRequest  $request  已驗證的請求，含 refresh_token 欄位
     * @param  RefreshAccessToken  $refreshAccessToken  換發邏輯 Service
     * @return JsonResponse 成功回傳新的 access_token/refresh_token；
     *                      失敗（token 無效或偵測到竊用）統一回 401，不透露細節
     */
    public function refresh(RefreshTokenRequest $request, RefreshAccessToken $refreshAccessToken): JsonResponse
    {
        try {
            $result = $refreshAccessToken->refresh($request->validated('refresh_token'));

            return response()->json($result, 200);
        } catch (InvalidRefreshTokenException|TokenReuseDetectedException $e) {
            return response()->json([], 401);
        }
    }

    /**
     * 使用者登入，驗證帳密並簽發新的 access token / refresh token。
     *
     * @param  LoginRequest  $request  已驗證的請求，含 account/password 欄位
     * @param  AuthenticateAndIssueTokens  $authenticateAndIssueTokens  登入邏輯 Service
     * @return JsonResponse 成功回傳 access_token/refresh_token；
     *                      帳密錯誤或速率限制統一回 401/429（由 account 服務決定）；
     *                      account 服務逾時或連線失敗回 503
     */
    public function login(LoginRequest $request, AuthenticateAndIssueTokens $authenticateAndIssueTokens): JsonResponse
    {
        try {
            $result = $authenticateAndIssueTokens->authenticate(
                account: $request->validated('account'),
                password: $request->validated('password'),
            );

            return response()->json($result, 200);
        } catch (AccountAuthenticationFailedException $e) {
            return response()->json([], 401);
        } catch (TooManyLoginAttemptsException $e) {
            return response()->json([], 429);
        } catch (AccountServiceUnavailableException $e) {
            return response()->json([], 503);
        }
    }
}
