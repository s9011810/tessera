<?php

namespace App\Services;

use App\Events\PasswordChanged;
use App\Exceptions\InvalidOldPasswordException;
use App\Exceptions\UserNotFoundException;
use App\Models\User;

class ChangePassword
{
    /**
     * 驗證舊密碼後更新為新密碼，並觸發 PasswordChanged 事件。
     *
     * 密碼寫入完成後觸發事件，交由 Listener 非同步通知 token 服務撤銷
     * 該使用者所有 refresh token（全裝置登出）。
     *
     * @param int $userId 要變更密碼的使用者 ID
     * @param string $oldPassword 使用者輸入的舊密碼，用於身分確認
     * @param string $newPassword 要設定的新密碼
     *
     * @return void
     *
     * @throws UserNotFoundException 找不到對應的使用者
     * @throws InvalidOldPasswordException 舊密碼比對錯誤
     */
    public function change(int $userId, string $oldPassword, string $newPassword): void
    {
        $user = $this->getUser($userId);

        if (! $user->comparePassword($oldPassword)) {
            throw new InvalidOldPasswordException;
        }

        $user->password = $newPassword;
        $user->password_changed_at = now();
        $user->save();
        event(new PasswordChanged($user->id));
    }

    /**
     * 依 userId 查找使用者，找不到時拋出專屬例外
     *
     * @return User 回傳查找到的使用者
     *
     * @throws UserNotFoundException 找不到對應的使用者
     */
    private function getUser(int $userId): User
    {
        $user = User::find($userId);

        if ($user === null) {
            throw new UserNotFoundException;
        }

        return $user;
    }
}
