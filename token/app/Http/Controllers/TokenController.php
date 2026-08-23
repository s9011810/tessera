<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidRefreshTokenException;
use App\Exceptions\TokenReuseDetectedException;
use App\Http\Requests\RefreshTokenRequest;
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
}
