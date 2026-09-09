<?php

namespace App\Services;

use App\Exceptions\InvalidServiceTokenException;

class VerifyServiceToken
{
    public function __construct(private readonly JwtVerifier $verifier) {}

    /**
     * 驗證 Service JWT 是否來自合法的服務、且對象是自己。
     *
     * 分別檢查 sub（簽發服務的身份）與 aud（預期接收方）兩項，
     * 任一項不符皆視為無效，統一拋出同一種例外，不透露是哪一項驗證失敗。
     *
     * @param string $serviceToken 待驗證的 Service JWT
     *
     * @return void
     *
     * @throws InvalidServiceTokenException sub 非合法服務身份，或 aud 不是本服務
     */
    public function verify(string $serviceToken): void
    {
        $decoded = $this->verifier->verify($serviceToken);

        if (! $this->isSubLegalService($decoded->sub)) {
            throw new InvalidServiceTokenException;
        }
        if (! $this->isAudForSelf($decoded->aud)) {
            throw new InvalidServiceTokenException;
        }
    }

    /**
     * 判斷 sub 是否為預期的合法服務身份。
     *
     * @param string $sub JWT 的 sub 欄位值，代表簽發此 token 的服務
     *
     * @return bool 是否等於 config 設定的預期服務身份
     */
    private function isSubLegalService(string $sub): bool
    {
        return $sub === config('jwt.expected_service_token_sub');
    }

    /**
     * 判斷 aud 是否為預期的合法接收方。
     *
     * @param string $aud JWT 的 aud 欄位值，代表接收方
     *
     * @return bool 是否等於 config 設定的接收方
     */
    private function isAudForSelf(string $aud): bool
    {
        return $aud === config('jwt.expected_service_token_aud');
    }
}
