<?php

namespace App\Http\Requests;

use App\Http\Controllers\AccountController;
use Illuminate\Foundation\Http\FormRequest;

/**
 * {@see AccountController::changePassword()} 的請求驗證。
 *
 * new_password 至少 8 碼，且不得包含 3 位以上連續重複數字。
 */
class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'old_password' => ['required', 'string'],
            'new_password' => [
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
