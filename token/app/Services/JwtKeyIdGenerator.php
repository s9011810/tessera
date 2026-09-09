<?php

namespace App\Services;


class JwtKeyIdGenerator
{
    /**
     * 依公鑰內容產生 kid（Key ID），用於 JWT header 標示簽章所用的金鑰。
     *
     * 取公鑰 PEM 內容的 SHA-256 hash 前 16 碼作為 kid，確保同一把金鑰
     * 永遠對應同一個 kid，簽發與驗證兩端才能一致比對。集中管理此邏輯，
     * 避免簽發端與 JWKS 端點各自計算導致 kid 不一致（曾發生過的問題）。
     *
     * 已知限制：公鑰檔案讀取失敗時，file_get_contents() 回傳 false，
     * 未檢查即傳入 hash()，可能導致難以追蹤的錯誤，尚未加上讀取失敗
     * 的防護。
     *
     * @return string 16 碼 kid
     */
    public function generate(): string
    {
        $publicKeyPem = file_get_contents(storage_path('keys/public.pem'));
        return substr(hash('sha256', $publicKeyPem), 0, 16);
    }
}
