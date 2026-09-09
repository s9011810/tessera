<?php

namespace App\Services;

class IssueServiceToken
{
    public function __construct(
        private readonly JwtSigner $signer,
        private readonly JwtKeyIdGenerator  $keyIdGenerator
    ){}

    /**
     * 簽發 Service JWT，用於服務對服務的呼叫身份驗證。
     *
     * sub 固定為本服務身份（token-service），aud 為目標服務，
     * 效期比 access token 更短（預設 5 分鐘），僅供單次服務間呼叫使用。
     *
     * @param string $targetService 目標服務名稱，寫入 aud 欄位
     *
     * @return string 簽發後的 Service JWT 字串
     */
    public function issue(string $targetService): string
    {
        $now = time();

        $payload = [
            'sub' => config('jwt.service_token_sub'),
            'aud' => $targetService,
            'iat' => $now,
            'exp' => $now + config('jwt.service_token_exp_time'),
        ];

        return $this->signer->sign($payload, $this->keyIdGenerator->generate());

    }
}
