<?php

namespace App\Exceptions;

use App\Http\Controllers\AccountController;
use App\Services\ChangePassword;
use Exception;

/**
 * 找不到對應的使用者。
 *
 * 由 {@see ChangePassword} 拋出，於
 * {@see AccountController::changePassword()} 與
 * InvalidOldPasswordException 一併攔截並統一回應 401，不透露具體原因。
 */
class UserNotFoundException extends Exception
{
    //
}
