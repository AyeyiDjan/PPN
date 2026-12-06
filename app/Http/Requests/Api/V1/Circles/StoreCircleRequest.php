<?php

namespace App\Http\Requests\Api\V1\Circles;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCircleRequest extends FormRequest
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

        if ($this->has('cadence_days') && $this->input('cadence_days') === '') {
            $payload['cadence_days'] = null;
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
        $uniqueName = Rule::unique('circles', 'name');
        if ($this->ignoreCircleId() !== null) {
            $uniqueName->ignore($this->ignoreCircleId());
        }

        return [
            'name' => ['required', 'string', 'max:100', $uniqueName],
            'color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'cadence_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    protected function ignoreCircleId(): ?int
    {
        return null;
    }
}
