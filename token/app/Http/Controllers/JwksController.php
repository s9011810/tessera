<?php

namespace App\Http\Controllers;

use App\Services\JwtKeyIdGenerator;
use Illuminate\Http\JsonResponse;

class JwksController extends Controller
{
    public function __construct(private JwtKeyIdGenerator $keyIdGenerator) {}

    /**
     * 產生 JWKS（JSON Web Key Set），提供 RSA 公鑰供其他服務驗證 JWT 簽章
     *
     * 將 storage/keys/public.pem 解析成結構化參數（n, e），
     * 並依 JWK（RFC 7517）規範組成標準 JSON 格式回傳。
     *
     * @return JsonResponse 回傳格式：{"keys": [{"kty": "RSA", "use": "sig", "alg": "RS256", "kid": string, "n": string, "e": string}]}
     */
    public function index(): JsonResponse
    {
        $publicKeyPem = file_get_contents(storage_path('keys/public.pem'));
        $keyDetails = openssl_pkey_get_details(openssl_pkey_get_public($publicKeyPem));

        $jwk = [
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => $this->keyIdGenerator->generate(),
            'n'   => $this->base64UrlEncode($keyDetails['rsa']['n']),
            'e'   => $this->base64UrlEncode($keyDetails['rsa']['e']),
        ];

        return response()->json(['keys' => [$jwk]]);
    }

    /**
     * 將資料以 base64url 編碼（RFC 4648 §5），供 JWK 的 n/e 欄位使用
     * *
     * * 與一般 base64 的差異：'+' 換成 '-'、'/' 換成 '_'，並移除結尾補位用的 '='，
     * * 避免與 URL 保留字元衝突。
     * *
     * * @param string $data 原始 binary 資料
     * * @return string base64url 編碼後的字串
   */
    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

}
