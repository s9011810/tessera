<?php

namespace App\Http\Controllers;

use App\Exceptions\AccountAlreadyExistsException;
use App\Exceptions\AccountLockedException;
use App\Exceptions\AuthenticationFailedException;
use App\Exceptions\TooManyAttemptsException;
use App\Http\Requests\AuthenticateAccountRequest;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\RegisterAccountRequest;
use App\Services\AuthenticateAccount;
use App\Services\ChangePassword;
use App\Services\RegisterAccount;
use Illuminate\Http\JsonResponse;

class AccountController extends Controller
{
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
        } catch (AuthenticationFailedException | AccountLockedException $e) {
            return response()->json([], 401);
        } catch (TooManyAttemptsException $e) {
            return response()->json([], 429);
        }
    }

    public function changePassword(
        ChangePasswordRequest $request,
        ChangePassword $changePassword
    ): JsonResponse {
        $changePassword->change(
            userId: $request->user()->id,
            oldPassword: $request->validated('old_password'),
            newPassword: $request->validated('new_password'),
        );

        return response()->json([], 200);
    }
}
