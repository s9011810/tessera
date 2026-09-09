<?php

namespace App\Http\Middleware;

use App\Services\JwtVerifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyAccessTokenMiddleware
{
    public function __construct(private JwtVerifier $verifier) {}

    /**
     * 驗證請求帶有合法的使用者 access token，並將使用者 ID 附加到 request 上。
     *
     * 只驗證簽章與效期，不檢查 aud（access token 不含此欄位，
     * 與 Service JWT 的驗證範圍不同）。
     *
     * @param Request $request
     * @param Closure $next
     *
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if ($token === null) {
            return response()->json([], 401);
        }

        try {
            $decoded = $this->verifier->verify($token);
        } catch (\Throwable $e) {
            return response()->json([], 401);
        }

        $request->attributes->set('authenticated_user_id', (int) $decoded->sub);

        return $next($request);
    }
}
