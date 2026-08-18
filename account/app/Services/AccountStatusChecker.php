<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\LoginFailureReason;
use App\Exceptions\AccountLockedException;
use App\Models\User;
use App\Support\LoginEventRecorder;

class AccountStatusChecker
{
    public function __construct(
        private readonly LoginEventRecorder $recorder,
    ) {
    }

    /**
     * 檢查帳號狀態是否允許登入（未被停用/鎖定，且鎖定期限未生效中）
     *
     * @param User $user 已確認存在的使用者
     * @param string $ipAddress 用於失敗記錄的來源 IP
     * @return void
     * @throws AccountLockedException 帳號狀態為 Locked/Disabled，或 locked_until 仍在未來
     */
    public function assertNotLocked(User $user, string $ipAddress): void
    {
        $this->assertStatusNotLocked($user, $ipAddress);
        $this->assertLockPeriodExpired($user, $ipAddress);
    }

    /**
     * 檢查帳號狀態欄位是否為 Locked 或 Disabled
     *
     * @param User $user 已確認存在的使用者
     * @param string $ipAddress 用於失敗記錄的來源 IP
     * @return void
     * @throws AccountLockedException 帳號狀態為 Locked 或 Disabled
     */
    private function assertStatusNotLocked(User $user, string $ipAddress): void
    {
        if (in_array($user->status, [AccountStatus::Locked, AccountStatus::Disabled], true)) {
            $this->recorder->recordFailure($user->account, $ipAddress, LoginFailureReason::AccountLocked);
            throw new AccountLockedException();
        }
    }

    /**
     * 檢查暫時性鎖定期限（locked_until）是否仍未到期
     *
     * @param User $user 已確認存在的使用者
     * @param string $ipAddress 用於失敗記錄的來源 IP
     * @return void
     * @throws AccountLockedException locked_until 仍在未來
     */
    private function assertLockPeriodExpired(User $user, string $ipAddress): void
    {
        if ($user->locked_until !== null && $user->locked_until->isFuture()) {
            $this->recorder->recordFailure($user->account, $ipAddress, LoginFailureReason::AccountLocked);
            throw new AccountLockedException();
        }
    }
}
