<?php

namespace App\Services;

use Firebase\JWT\JWT;

class JwtSigner
{
    /**
     * 用私鑰對 payload 進行 RS256 簽章，產生 JWT 字串。
     *
     * 集中處理簽章邏輯，供 access token、Service JWT 等不同用途的
     * 簽發流程共用，呼叫端只需準備好 payload 與 kid，不需要知道
     * 私鑰檔案路徑或簽章演算法細節。
     *
     * 已知限制：私鑰檔案讀取失敗時，file_get_contents() 回傳 false，
     * 未檢查即傳入 JWT::encode()，可能導致難以追蹤的錯誤，尚未加上
     * 讀取失敗的防護。
     *
     * @param  array  $payload  JWT payload 內容
     * @param  string  $kid  金鑰識別碼，寫入 JWT header
     * @return string 簽發後的 JWT 字串
     *
     * @throws \RuntimeException 私鑰檔案讀取失敗
     */
    public function sign(array $payload, string $kid): string
    {
        $privateKey = file_get_contents(storage_path('keys/private.pem'));

        if ($privateKey === false) {
            throw new \RuntimeException('Failed to read private key file');
        }

        return JWT::encode($payload, $privateKey, config('jwt.algorithm'), $kid);
    }
}
