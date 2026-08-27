<?php

namespace App\Services;

use App\Models\RefreshToken;

class RevokeService
{
    /**
     * 撤銷指定使用者名下所有未撤銷的 refresh token。
     *
     * 用於密碼變更事件觸發的全裝置登出——不論這些 token 屬於哪一條
     * rotation 鏈（family），全部一併撤銷，與 RefreshAccessToken 裡
     * 只針對單一 family 撤銷的邏輯不同。
     *
     * @param int $userId 要撤銷所有 refresh token 的使用者 ID
     *
     * @return void
     */
    public function revokeAllByUserId(int $userId): void
    {
        RefreshToken::where('user_id', $userId)
            ->where('revoked', false)
            ->update(['revoked' => true, 'revoked_at' => now()]);
    }
}
