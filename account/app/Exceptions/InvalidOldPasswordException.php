<?php

namespace App\Exceptions;

use App\Http\Controllers\AccountController;
use App\Services\ChangePassword;
use Exception;

/**
 * 變更密碼時舊密碼比對錯誤。
 *
 * 由 {@see ChangePassword::change()} 拋出，於
 * {@see AccountController::changePassword()} 與
 * UserNotFoundException 一併攔截並統一回應 401，不透露具體原因。
 */
class InvalidOldPasswordException extends Exception
{
    //
}
