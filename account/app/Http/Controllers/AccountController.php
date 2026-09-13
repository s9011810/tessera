<?php

namespace App\Http\Controllers;

use App\Exceptions\AccountAlreadyExistsException;
use App\Exceptions\AccountAuthenticationFailedException;
use App\Exceptions\AccountLockedException;
use App\Exceptions\InvalidOldPasswordException;
use App\Exceptions\TooManyLoginAttemptsException;
use App\Exceptions\UserNotFoundException;
use App\Http\Requests\AuthenticateAccountRequest;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\RegisterAccountRequest;
use App\Services\AuthenticateAccount;
use App\Services\ChangePassword;
use App\Services\RegisterAccount;
use Illuminate\Http\JsonResponse;

class AccountController extends Controller
{
    /**
     * 註冊新帳號。
     *
     * @param  RegisterAccountRequest  $request  已驗證的請求，含 account/password 欄位
     * @param  RegisterAccount  $registerAccount  帳號註冊邏輯 Service
     * @return JsonResponse 成功回傳新使用者 ID（201）；帳號已存在回 409，不透露細節
     */
    public function register(
        RegisterAccountRequest $request,
        RegisterAccount $registerAccount
    ): JsonResponse {
        try {
            $userId = $registerAccount->register(
                account: $request->validated('account'),
                password: $request->validated('password'),
                ipAddress: $request->ip(),
            );

            return response()->json(['user_id' => $userId], 201);
        } catch (AccountAlreadyExistsException $e) {
            return response()->json([], 409);
        }
    }

    /**
     * 帳號密碼登入驗證。
     *
     * @param  AuthenticateAccountRequest  $request  已驗證的請求，含 account/password 欄位
     * @param  AuthenticateAccount  $authenticateAccount  帳密驗證邏輯 Service
     * @return JsonResponse 成功回傳使用者 ID（200）；帳密錯誤或帳號鎖定統一回 401（不透露細節，
     *                      防止帳號枚舉）；超過嘗試次數回 429
     */
    public function authenticate(
        AuthenticateAccountRequest $request,
        AuthenticateAccount $authenticateAccount
    ): JsonResponse {
        try {
            $userId = $authenticateAccount->authenticate(
                account: $request->validated('account'),
                password: $request->validated('password'),
                ipAddress: $request->ip(),
            );

            return response()->json(['user_id' => $userId], 200);
        } catch (AccountAuthenticationFailedException|AccountLockedException $e) {
            return response()->json([], 401);
        } catch (TooManyLoginAttemptsException $e) {
            return response()->json([], 429);
        }
    }

    /**
     * 變更已登入使用者的密碼。
     *
     * 密碼變更成功後會觸發 PasswordChanged 事件，非同步通知 token 服務
     * 撤銷該使用者所有 refresh token（全裝置登出）。
     *
     * @param  ChangePasswordRequest  $request  已驗證的請求，含 old_password/new_password 欄位
     * @param  ChangePassword  $changePassword  密碼變更邏輯 Service
     * @return JsonResponse 成功回傳 200，body 為空；舊密碼錯誤或使用者不存在統一回 401，
     *                      不透露具體原因（防止洩漏系統內部狀態）
     */
    public function changePassword(
        ChangePasswordRequest $request,
        ChangePassword $changePassword
    ): JsonResponse {
        try {
            $changePassword->change(
                userId: $request->attributes->get('authenticated_user_id'),
                oldPassword: $request->validated('old_password'),
                newPassword: $request->validated('new_password'),
            );

            return response()->json([], 200);
        } catch (InvalidOldPasswordException|UserNotFoundException $e) {
            return response()->json([], 401);
        }
    }
}
