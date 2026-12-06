<?php

namespace App\Http\Requests\Api\V1\Relationships;

use App\Models\RelationshipType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRelationshipTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payload = [];

        foreach (['category', 'forward_label', 'reciprocal_label'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $payload[$field] = trim($this->input($field));
            }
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
        $prefix = $this->isUpdate() ? ['sometimes'] : [];

        return [
            'category' => array_merge($prefix, ['required', 'string', Rule::in(RelationshipType::CATEGORIES)]),
            'forward_label' => array_merge($prefix, ['required', 'string', 'max:80']),
            'reciprocal_label' => array_merge($prefix, ['required', 'string', 'max:80']),
        ];
    }

    protected function isUpdate(): bool
    {
        return false;
    }
}
