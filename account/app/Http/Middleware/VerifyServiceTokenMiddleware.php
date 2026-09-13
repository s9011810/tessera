<?php

namespace App\Http\Middleware;

use App\Exceptions\AccountServiceUnavailableException;
use App\Services\VerifyServiceToken;
use Closure;
use Illuminate\Http\Request;

class VerifyServiceTokenMiddleware
{
    public function __construct(private readonly VerifyServiceToken $verifyServiceToken) {}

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
