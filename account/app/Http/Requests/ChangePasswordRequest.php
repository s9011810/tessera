<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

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
