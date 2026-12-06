<?php

namespace App\Http\Requests\Api\V1\Relationships;

use App\Models\Contact;
use App\Models\RelationshipType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreRelationshipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payload = [];

        if (! $this->has('from') && $this->has('contact_a_id')) {
            $payload['from'] = $this->input('contact_a_id');
        }
        if (! $this->has('to') && $this->has('contact_b_id')) {
            $payload['to'] = $this->input('contact_b_id');
        }
        if (! $this->has('label') && $this->has('custom_forward_label')) {
            $payload['label'] = $this->input('custom_forward_label');
        }
        if (! $this->has('reciprocal') && $this->has('custom_reciprocal_label')) {
            $payload['reciprocal'] = $this->input('custom_reciprocal_label');
        }
        if (! $this->has('note') && $this->has('notes')) {
            $payload['note'] = $this->input('notes');
        }

        if ($payload !== []) {
            $this->merge($payload);
        }

        $normalized = [];

        foreach (['from', 'to'] as $endpoint) {
            if ($this->has($endpoint)) {
                $val = $this->input($endpoint);
                if (is_string($val)) {
                    $trimmed = trim($val);
                    if (strtolower($trimmed) === 'owner') {
                        $normalized[$endpoint] = 'owner';
                    } elseif ($trimmed === '') {
                        $normalized[$endpoint] = null;
                    } elseif (is_numeric($trimmed)) {
                        $normalized[$endpoint] = (int) $trimmed;
                    } else {
                        $normalized[$endpoint] = $trimmed;
                    }
                }
            }
        }

        foreach (['relationship_type', 'category', 'label', 'reciprocal', 'note'] as $strField) {
            if ($this->has($strField) && is_string($this->input($strField))) {
                $trimmed = trim($this->input($strField));
                $normalized[$strField] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($this->has('relationship_type_id')) {
            $typeId = $this->input('relationship_type_id');
            if ($typeId === '' || $typeId === null) {
                $normalized['relationship_type_id'] = null;
            } elseif (is_numeric($typeId)) {
                $normalized['relationship_type_id'] = (int) $typeId;
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $prefix = $this->isUpdate() ? ['sometimes'] : [];

        $endpointRule = static function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === 'owner') {
                return;
            }

            if ((is_int($value) || ctype_digit((string) $value)) && (int) $value > 0) {
                if (Contact::query()->whereKey((int) $value)->exists()) {
                    return;
                }
            }

            $fail("The selected {$attribute} must be 'owner' or an existing contact.");
        };

        return [
            'from' => array_merge($prefix, ['required', $endpointRule]),
            'to' => array_merge($prefix, ['required', $endpointRule]),
            'relationship_type_id' => ['sometimes', 'nullable', 'integer', 'exists:relationship_types,id'],
            'relationship_type' => ['sometimes', 'nullable', 'string', 'max:80'],
            'category' => ['sometimes', 'nullable', 'string', Rule::in(RelationshipType::CATEGORIES)],
            'label' => ['sometimes', 'nullable', 'string', 'max:80'],
            'reciprocal' => ['sometimes', 'nullable', 'string', 'max:80'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->has('from') && $this->has('to')) {
                $from = (string) $this->input('from');
                $to = (string) $this->input('to');
                if ($from !== '' && $from === $to) {
                    $validator->errors()->add('to', 'Select two different people to create a relationship link.');
                }
            }

            $hasTypeId = $this->filled('relationship_type_id');
            $typeName = trim((string) ($this->input('relationship_type') ?? ''));
            $hasLabel = $this->filled('label');

            $shouldValidateType = ! $this->isUpdate()
                || $this->has('relationship_type_id')
                || $this->has('relationship_type')
                || $this->has('label');

            if (! $shouldValidateType) {
                return;
            }

            if (! $hasTypeId && ($typeName === '' || $typeName === '__custom__') && ! $hasLabel) {
                $validator->errors()->add('label', 'Please provide a forward relationship label.');

                return;
            }

            if (! $hasTypeId && $typeName !== '' && $typeName !== '__custom__' && ! $hasLabel) {
                $exists = RelationshipType::query()
                    ->whereRaw('LOWER(forward_label) = ?', [mb_strtolower($typeName)])
                    ->exists();

                if (! $exists) {
                    $validator->errors()->add('relationship_type', 'The selected relationship type is invalid.');
                }
            }
        });
    }

    protected function isUpdate(): bool
    {
        return false;
    }
}
