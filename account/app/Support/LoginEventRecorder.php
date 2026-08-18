<?php

namespace App\Support;

use App\Enums\LoginFailureReason;
use App\Models\LoginFailure;
use App\Models\LoginSuccess;

class LoginEventRecorder
{
    /**
     * 記錄一筆登入失敗事件
     *
     * @param string $account 使用者輸入帳號
     * @param string $ipAddress 來源 IP
     * @param LoginFailureReason $reason 失敗原因
     * @return void
     */
    public static function recordFailure(string $account, string $ipAddress, LoginFailureReason $reason): void
    {
        LoginFailure::create([
            'account' => $account,
            'ip_address' => $ipAddress,
            'failure_reason' => $reason,
            'attempted_at' => now(),
        ]);
    }

    /**
     * 記錄一筆登入成功事件
     *
     * @param int $userId 使用者 ID（users.id）
     * @param string $ipAddress 來源 IP
     * @return void
     */
    public static function recordSuccess(int $userId, string $ipAddress): void
    {
        LoginSuccess::create([
            'user_id' => $userId,
            'ip_address' => $ipAddress,
            'logged_at' => now(),
        ]);
    }
}
