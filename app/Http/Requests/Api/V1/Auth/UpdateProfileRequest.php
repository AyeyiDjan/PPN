<?php

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'current_password' => [
                Rule::requiredIf(fn (): bool => mb_strtolower(trim((string) $this->input('email'))) !== mb_strtolower((string) $this->user()?->email)),
                'nullable',
                'string',
            ],
        ];
    }
}
