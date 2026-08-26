<?php

namespace App\Services;

class RefreshTokenHasher
{
    /**
     * 將 refresh token 明碼轉換成儲存用的雜湊值。
     *
     * 集中管理雜湊演算法，避免簽發（IssueRefreshToken）與驗證
     * （RefreshAccessToken）兩處各自寫死演算法，未來換演算法時
     * 漏改其中一處會導致查詢失效。
     *
     * @param string $rawToken refresh token 明碼
     *
     * @return string 雜湊後的字串（目前使用 SHA-256）
     */
    public function hash(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }
}
