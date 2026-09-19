<?php

namespace App\Http\Requests;

use App\Http\Controllers\TokenController;
use Illuminate\Foundation\Http\FormRequest;

/**
 * {@see TokenController::login()} 的請求驗證，
 * 要求 account/password 皆為必填字串。
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'account' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }
}
