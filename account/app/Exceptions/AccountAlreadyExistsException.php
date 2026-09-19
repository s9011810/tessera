<?php

namespace App\Exceptions;

use App\Http\Controllers\AccountController;
use App\Services\RegisterAccount;
use Exception;

/**
 * 註冊時帳號已存在。
 *
 * 由 {@see RegisterAccount::register()} 拋出，
 * 於 {@see AccountController::register()} 攔截並回應 409。
 */
class AccountAlreadyExistsException extends Exception
{
    //
}
