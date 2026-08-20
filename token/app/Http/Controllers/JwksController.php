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

    /**
     * 依公鑰內容產生 kid（Key ID），用於 JWT header 標示簽章所用的金鑰
     *
     * 取公鑰 PEM 內容的 SHA-256 hash 前 16 碼作為 kid，
     * 確保同一把金鑰永遠對應同一個 kid，簽發與驗證兩端才能一致比對。
     * 未來若需輪替金鑰，可讓 JWKS 的 keys 陣列回傳多把、各自帶不同 kid。
     *
     * @param string $publicKeyPem 公鑰 PEM 內容
     * @return string 16 碼 kid
     */
    private function generateKid(string $publicKeyPem): string
    {
        // 用公鑰內容算 hash 當 kid，同一把 key 每次算出來的 kid 固定不變
        return substr(hash('sha256', $publicKeyPem), 0, 16);
    }
}
