<?php

namespace App\Http\Requests\Api\V1\Reconnect;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcessCheckinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payload = [];

        foreach (['mode', 'method', 'snooze_duration'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $payload[$field] = trim($this->input($field));
            }
        }

        foreach (['checked_in_at', 'note', 'snooze_until', 'snooze_reason'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $payload[$field] = $trimmed === '' ? null : $trimmed;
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
        return [
            'contact_id' => ['required', 'integer', 'exists:contacts,id'],
            'mode' => ['required', 'string', Rule::in(['checkin', 'snooze'])],
            'method' => [
                'required_if:mode,checkin',
                'nullable',
                'string',
                Rule::in(['Phone Call', 'WhatsApp', 'In-Person', 'Email', 'Call', 'Meeting', 'WhatsApp / Message']),
            ],
            'checked_in_at' => ['sometimes', 'nullable', 'date'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'snooze_duration' => [
                'required_if:mode,snooze',
                'nullable',
                'string',
                Rule::in(['3_days', '1_week', '2_weeks', '1_month', 'custom']),
            ],
            'snooze_until' => [
                'required_if:snooze_duration,custom',
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:today',
            ],
            'snooze_reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
