<?php

namespace App\Http\Requests;

use App\Http\Controllers\AccountController;
use Illuminate\Foundation\Http\FormRequest;

/**
 * {@see AccountController::register()} 的請求驗證。
 *
 * account 需 8～64 碼且同時包含大小寫字母與數字；password 至少 8 碼，
 * 且不得包含 3 位以上連續重複數字。
 */
class RegisterAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'account' => [
                'required',
                'string',
                'min:8',
                'max:64',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)[a-zA-Z0-9]+$/',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                function ($attribute, $value, $fail) {
                    if (preg_match('/(\d)\1{2,}/', $value)) {
                        $fail('密碼不能包含連續重複數字。');
                    }
                },
            ],
        ];
    }
}
