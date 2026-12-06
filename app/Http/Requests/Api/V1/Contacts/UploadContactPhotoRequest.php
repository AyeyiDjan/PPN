<?php

namespace App\Http\Requests\Api\V1\Contacts;

use Illuminate\Foundation\Http\FormRequest;

class UploadContactPhotoRequest extends FormRequest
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
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
