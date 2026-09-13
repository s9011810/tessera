<?php

namespace App\Services;

use App\Enums\LoginFailureReason;
use App\Exceptions\AccountAuthenticationFailedException;
use App\Exceptions\AccountLockedException;
use App\Exceptions\TooManyLoginAttemptsException;
use App\Models\User;
use App\Support\LoginEventRecorder;
use App\Support\WindowedCounter;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthenticateAccount
{
    public function __construct(
        private readonly AccountStatusChecker $statusChecker,
        private readonly WindowedCounter $counter,
        private readonly LoginEventRecorder $recorder

    ) {}

    /**
     * 執行帳號密碼認證，並套用速率限制與帳號鎖定檢查
     *
     * 認證成功後會重置帳號的失敗計數與鎖定狀態；失敗則交由呼叫端依例外型別
     * 決定後續處理（例如提示使用者剩餘嘗試次數）。
     *
     * @param  string  $account  使用者輸入帳號
     * @param  string  $password  使用者輸入密碼
     * @param  string  $ipAddress  用於速率限制判斷與失敗記錄的來源 IP
     * @return int 認證成功的使用者 ID（users.id）
     *
     * @throws TooManyLoginAttemptsException 短時間內嘗試次數過多，觸發 rate limit
     * @throws AccountLockedException 帳號已被鎖定
     * @throws AccountAuthenticationFailedException 帳號或密碼錯誤
     * @throws \Throwable 其他未預期的例外，記錄後原樣往外拋
     */
    public function authenticate(string $account, string $password, string $ipAddress): int
    {
        try {
            $this->assertNotRateLimited($account, $ipAddress);

            $user = $this->checkAccountAlive($account, $ipAddress);
            $this->statusChecker->assertNotLocked($user, $ipAddress);

            if ($this->isLogin($user, $password, $ipAddress)) {
                $this->resetAccountStatus($user, $ipAddress);

                return $user->id;
            }

            throw new AccountAuthenticationFailedException;
        } catch (AccountAuthenticationFailedException|AccountLockedException|TooManyLoginAttemptsException $e) {
            // 業務邏輯例外直接往外拋，不記錄為 unexpected error
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Unexpected error in AuthenticateAccount', [
                'account' => $account,
                'ip_address' => $ipAddress,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * 檢查帳號與 IP 是否已達登入嘗試次數上限（速率限制）
     *
     * @param  string  $account  使用者輸入帳號
     * @param  string  $ipAddress  來源 IP
     *
     * @throws TooManyLoginAttemptsException 帳號或 IP 任一達到嘗試次數上限
     */
    private function assertNotRateLimited(string $account, string $ipAddress): void
    {
        $this->assertAccountNotRateLimitedByLogin($account, $ipAddress);
        $this->assertIpNotRateLimitedByLogin($account, $ipAddress);
    }

    /**
     * 組出帳號在 Redis 中的登入嘗試計數 key
     *
     * @param  string  $account  使用者輸入帳號
     */
    private function accountRateLimitKey(string $account): string
    {
        return "login_attempts:account:{$account}";
    }

    /**
     * 組出來源 IP 在 Redis 中的登入嘗試計數 key
     *
     * @param  string  $ipAddress  來源 IP
     */
    private function ipRateLimitKey(string $ipAddress): string
    {
        return "login_attempts:ip:{$ipAddress}";
    }

    /**
     * 檢查帳號本身是否達到登入嘗試次數上限
     *
     * @param  string  $account  使用者輸入帳號
     * @param  string  $ipAddress  用於失敗記錄的來源 IP
     *
     * @throws TooManyLoginAttemptsException 帳號嘗試次數達上限
     */
    private function assertAccountNotRateLimitedByLogin(string $account, string $ipAddress): void
    {
        $accountCount = $this->counter->count($this->accountRateLimitKey($account));

        if ($accountCount >= config('security.login_rate_limit.account_attempt_limit')) {
            $this->recorder->recordFailure($account, $ipAddress, LoginFailureReason::RateLimitedAccount);
            throw new TooManyLoginAttemptsException;
        }
    }

    /**
     * 檢查來源 IP 是否達到登入嘗試次數上限
     *
     * @param  string  $account  用於失敗記錄的使用者帳號
     * @param  string  $ipAddress  來源 IP
     *
     * @throws TooManyLoginAttemptsException IP 嘗試次數達上限
     */
    private function assertIpNotRateLimitedByLogin(string $account, string $ipAddress): void
    {
        $ipCount = $this->counter->count($this->ipRateLimitKey($ipAddress));
        if ($ipCount >= config('security.login_rate_limit.ip_attempt_limit')) {
            $this->recorder->recordFailure($account, $ipAddress, LoginFailureReason::RateLimitedIp);
            throw new TooManyLoginAttemptsException;
        }
    }

    /**
     * 遞增帳號的登入失敗計數器，並重新設定時間窗口
     *
     * @param  string  $account  使用者輸入帳號
     * @return int 遞增後的目前失敗次數
     */
    private function incrementAccountAttemptCounter(string $account): int
    {
        return $this->counter->increment(
            $this->accountRateLimitKey($account),
            config('security.login_rate_limit.account_attempt_window')
        );
    }

    /**
     * 遞增來源 IP 的登入失敗計數器，並重新設定時間窗口
     *
     * @param  string  $ipAddress  來源 IP
     * @return int 遞增後的目前失敗次數
     */
    private function incrementIpAttemptCounter(string $ipAddress): int
    {
        return $this->counter->increment(
            $this->ipRateLimitKey($ipAddress),
            config('security.login_rate_limit.ip_attempt_window')
        );
    }

    /**
     * 依帳號查找使用者，若不存在則遞增 IP 嘗試計數、記錄失敗原因並拋出例外
     *
     * 帳號不存在時仍會執行一次假的 bcrypt 運算，避免回應時間與帳號存在但密碼錯誤
     * 的情況產生明顯差異（timing attack 防護）。
     *
     * @param  string  $account  使用者輸入帳號
     * @param  string  $ipAddress  用於失敗記錄與速率限制計數的來源 IP
     *
     * @throws AccountAuthenticationFailedException 帳號不存在
     */
    private function checkAccountAlive(string $account, string $ipAddress): User
    {
        $user = User::byAccount($account)->first();

        if ($user === null) {
            $this->incrementIpAttemptCounter($ipAddress);

            Hash::check('dummy', '$2y$'.config('security.bcrypt_cost').'$'.str_repeat('a', 53));

            $this->recorder->recordFailure($account, $ipAddress, LoginFailureReason::AccountNotFound);
            throw new AccountAuthenticationFailedException;
        }

        return $user;
    }

    /**
     * 驗證密碼是否正確；錯誤時遞增帳號與 IP 的失敗計數並記錄失敗原因
     *
     * @param  User  $user  已確認存在的使用者
     * @param  string  $password  使用者輸入密碼
     * @param  string  $ipAddress  來源 IP
     * @return bool 密碼是否正確
     */
    private function isLogin(User $user, string $password, string $ipAddress): bool
    {
        if (! $user->comparePassword($password)) {
            $this->incrementIpAttemptCounter($ipAddress);
            $accountFailureCount = $this->incrementAccountAttemptCounter($user->account);
            $this->recorder->recordFailure($user->account, $ipAddress, LoginFailureReason::WrongPassword);

            if ($accountFailureCount >= config('security.login_rate_limit.account_attempt_limit')) {
                $this->lockAccount($user);
            }

            return false;
        }

        return true;
    }

    /**
     * 認證成功後重置帳號的速率限制計數，並記錄本次登入成功
     *
     * @param  User  $user  認證成功的使用者
     * @param  string  $ipAddress  來源 IP
     */
    private function resetAccountStatus(User $user, string $ipAddress): void
    {
        $this->counter->reset($this->accountRateLimitKey($user->account));
        $this->counter->reset($this->ipRateLimitKey($ipAddress));

        $this->recorder->recordSuccess($user->id, $ipAddress);

    }

    /**
     * 將帳號鎖定至指定時長後解除，並寫入 DB 使鎖定狀態可跨 Redis 重啟存活
     *
     * @param  User  $user  已達失敗次數上限的使用者
     */
    private function lockAccount(User $user): void
    {
        $user->locked_until = now()->addSeconds(config('security.login_rate_limit.account_lock_duration'));
        $user->save();
    }
}
