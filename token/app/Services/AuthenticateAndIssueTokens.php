<?php

namespace App\Services;

use App\Exceptions\AccountAuthenticationFailedException;
use App\Exceptions\AccountServiceUnavailableException;
use App\Exceptions\TooManyLoginAttemptsException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class AuthenticateAndIssueTokens
{
    public function __construct(
        private readonly IssueServiceToken $issueServiceToken,
        private readonly IssueRefreshToken $issueRefreshToken,
        private readonly IssueAccessToken $issueAccessToken,
    ) {}

    /**
     * 驗證帳密（透過 account 服務）並簽發新的 access token / refresh token。
     *
     * 流程：
     * 1. 簽發 Service JWT，代表 token 服務向 account 服務證明身分
     * 2. 同步呼叫 account 的 /authenticate，帳密驗證失敗或連線問題於此處分流
     * 3. 驗證成功後，無條件呼叫 issueForNewFamily()——登入永遠開啟一條全新的 rotation 鏈
     *
     * @return array{access_token: string, refresh_token: string}
     *
     * @throws AccountAuthenticationFailedException 帳密錯誤（account 回 401）
     * @throws TooManyLoginAttemptsException 超過嘗試次數（account 回 429）
     * @throws AccountServiceUnavailableException account 服務逾時或連線失敗
     */
    public function authenticate(string $account, string $password): array
    {
        $serviceJwt = $this->issueServiceToken->issue('account-service');

        try {
            $response = Http::withToken($serviceJwt)
                ->timeout(config('services.account.timeout'))
                ->post(config('services.account.url').'/api/account/authenticate', [
                    'account' => $account,
                    'password' => $password,
                ]);
        } catch (ConnectionException $e) {
            throw new AccountServiceUnavailableException(previous: $e);
        }

        if ($response->status() === 401) {
            throw new AccountAuthenticationFailedException;
        }

        if ($response->status() === 429) {
            throw new TooManyLoginAttemptsException;
        }

        if ($response->failed()) {
            throw new AccountServiceUnavailableException;
        }

        $userId = $response->json('user_id');

        $issued = $this->issueRefreshToken->issueForNewFamily($userId);
        $accessToken = $this->issueAccessToken->issue($userId);

        return [
            'access_token' => $accessToken,
            'refresh_token' => $issued['raw_token'],
        ];
    }
}
