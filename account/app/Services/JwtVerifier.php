<?php

namespace App\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class JwtVerifier
{
    /**
     * 驗證來自 token 服務簽發的 JWT，並回傳解碼後的 payload。
     *
     * @param  string  $token  待驗證的 JWT 字串
     * @return stdClass 解碼後的 JWT payload 物件
     */
    public function verify(string $token): object
    {
        $jwks = $this->fetchJwks();

        return JWT::decode($token, JWK::parseKeySet($jwks));
    }

    /**
     * 透過 HTTP 向 token 服務取得 JWKS（JSON Web Key Set），用於驗證 JWT 簽章。
     *
     * 會驗證回應內容是否為合法陣列，避免 token 服務回傳非預期格式時，
     * 讓錯誤資料悄悄流入後續的簽章驗證流程。
     *
     * @return array JWKS 內容，格式為 {"keys": [...]}
     *
     * @throws ConnectionException token 服務無法連線
     * @throws \RuntimeException token 服務回傳的內容不是合法陣列
     */
    private function fetchJwks(): array
    {
        $response = Http::get(config('jwt.jwks_url'));

        $jwks = $response->json();

        if (! is_array($jwks)) {
            throw new \RuntimeException('Invalid JWKS response from token service');
        }

        return $jwks;
    }
}
