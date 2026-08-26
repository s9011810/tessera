<?php

namespace App\Services;

use App\Events\PasswordChanged;
use App\Exceptions\InvalidOldPasswordException;
use App\Exceptions\UserNotFoundException;
use App\Models\User;

class ChangePassword
{
    /**
     * 更新密碼 比對密碼
     *
     * @throws InvalidOldPasswordException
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
