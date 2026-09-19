<?php

namespace App\Http\Middleware;

use App\Exceptions\AccountServiceUnavailableException;
use App\Services\VerifyServiceToken;
use Closure;
use Illuminate\Http\Request;

/**
 * 驗證請求帶有合法的 service-to-service JWT，用於保護僅供 token 服務呼叫的端點。
 *
 * 註冊為 `verify.service.token` middleware alias（見 bootstrap/app.php）。
 */
class VerifyServiceTokenMiddleware
{
    public function __construct(private readonly VerifyServiceToken $verifyServiceToken) {}

    /**
     * 驗證 Authorization header 中的 service token；驗證失敗或服務逾時皆回應 401。
     */
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();

        if ($token === null) {
            return response()->json([], 401);
        }

        try {
            $this->verifyServiceToken->verify($token);
        } catch (AccountServiceUnavailableException $e) {
            return response()->json([], 401);
        }

        return $next($request);
    }
}
