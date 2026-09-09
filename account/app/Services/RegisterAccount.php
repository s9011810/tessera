<?php

namespace App\Services;

use App\Exceptions\AccountAlreadyExistsException;
use App\Models\User;
use App\Support\WindowedCounter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

readonly class RegisterAccount
{
    public function __construct(
        private WindowedCounter $counter,
    ) {}

    /**
     * 帳號註冊與檢測註冊次數
     *
     * @param  string  $account  使用者輸入帳號
     * @param  string  $password  使用者輸入密碼
     * @param  string  $ipAddress  用於速率限制判斷與失敗記錄的來源 IP
     * @return int 認證成功的使用者 ID（users.id）
     *
     * @throws AccountAlreadyExistsException
     */
    public function register(string $account, string $password, string $ipAddress): int
    {
        $this->recordRegistrationAttempt($ipAddress);

        $user = $this->createAccount($account, $password);

        return $user->id;
    }

    /**
     * @param  string  $account  使用者輸入帳號
     * @param  string  $password  使用者輸入密碼
     * @return User 回傳 User model
     *
     * @throws AccountAlreadyExistsException
     */
    private function createAccount(string $account, string $password): User
    {
        try {
            return User::create([
                'account' => $account,
                'password' => $password,
            ]);
        } catch (QueryException $e) {
            if ($this->isDuplicateKeyError($e)) {
                throw new AccountAlreadyExistsException;
            }

            Log::error('Unexpected error in RegisterAccount', [
                'account' => $account,
                'exception' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 判斷此例外是否為資料庫的重複鍵值錯誤（SQL state 23000，通常對應 unique 約束衝突）
     *
     * @param  QueryException  $e  資料庫操作拋出的例外
     * @return bool 是否為重複鍵值錯誤
     */
    private function isDuplicateKeyError(QueryException $e): bool
    {
        return $e->getCode() === '23000';
    }

    /**
     * 遞增來源 IP 的註冊嘗試計數，並在超過門檻時記錄可疑流量警告（不阻擋請求）
     *
     * @param  string  $ipAddress  來源 IP
     * @return void
     */
    private function recordRegistrationAttempt(string $ipAddress): void
    {
        $count = $this->counter->increment("register_attempts:ip:{$ipAddress}", config('security.register_rate_limit.rate_window'));

        if ($count > config('security.register_rate_limit.ip_usage_limit')) {
            Log::warning('Suspicious registration rate from IP', [
                'ip_address' => $ipAddress,
                'count_in_window' => $count,
            ]);
        }
    }
}
