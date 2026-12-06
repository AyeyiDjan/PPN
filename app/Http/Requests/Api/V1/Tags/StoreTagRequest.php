<?php

namespace App\Http\Requests\Api\V1\Tags;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payload = [];

        if ($this->has('name') && is_string($this->input('name'))) {
            $payload['name'] = trim($this->input('name'));
        }

        if ($this->has('color') && is_string($this->input('color'))) {
            $trimmedColor = strtoupper(trim($this->input('color')));
            $payload['color'] = $trimmedColor === '' ? null : $trimmedColor;
        }

        if ($this->has('description') && is_string($this->input('description'))) {
            $trimmed = trim($this->input('description'));
            $payload['description'] = $trimmed === '' ? null : $trimmed;
        }

        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $uniqueName = Rule::unique('tags', 'name');
        if ($this->ignoreTagId() !== null) {
            $uniqueName->ignore($this->ignoreTagId());
        }

        return [
            'name' => ['required', 'string', 'max:80', $uniqueName],
            'color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    protected function ignoreTagId(): ?int
    {
        return null;
    }
}
