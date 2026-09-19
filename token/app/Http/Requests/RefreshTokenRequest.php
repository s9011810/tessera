<?php

namespace App\Http\Requests;

use App\Http\Controllers\TokenController;
use Illuminate\Foundation\Http\FormRequest;

/**
 * {@see TokenController::refresh()} 的請求驗證，
 * 要求 refresh_token 為必填字串。
 */
class RefreshTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'refresh_token' => ['required', 'string'],
        ];
    }
}
