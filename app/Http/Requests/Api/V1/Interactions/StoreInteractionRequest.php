<?php

namespace App\Http\Requests\Api\V1\Interactions;

use App\Models\Interaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInteractionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payload = [];

        foreach (['type', 'occurred_at', 'notes'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $payload[$field] = trim($this->input($field));
            }
        }

        foreach (['summary', 'followup_date', 'followup_note'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $payload[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($this->has('schedule_followup')) {
            $schedule = filter_var($this->input('schedule_followup'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($schedule === false) {
                $payload['followup_date'] = null;
                $payload['followup_note'] = null;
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
            'contact_id' => array_merge($prefix, ['required', 'integer', 'exists:contacts,id']),
            'type' => array_merge($prefix, ['required', 'string', Rule::in(Interaction::TYPES)]),
            'occurred_at' => array_merge($prefix, ['required', 'date']),
            'summary' => ['sometimes', 'nullable', 'string', 'max:200'],
            'notes' => array_merge($prefix, ['required', 'string', 'max:10000']),
            'schedule_followup' => ['sometimes', 'boolean'],
            'followup_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'followup_note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    protected function isUpdate(): bool
    {
        return false;
    }
}
