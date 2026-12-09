<?php

namespace App\Http\Requests\Api\V1\Reconnect;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCadenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payload = [];

        if ($this->has('cadence_mode') && is_string($this->input('cadence_mode'))) {
            $payload['cadence_mode'] = trim($this->input('cadence_mode'));
        }

        if ($this->has('next_checkin_date') && is_string($this->input('next_checkin_date'))) {
            $trimmed = trim($this->input('next_checkin_date'));
            $payload['next_checkin_date'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->has('next_checkin_time') && is_string($this->input('next_checkin_time'))) {
            $trimmedTime = trim($this->input('next_checkin_time'));
            if ($trimmedTime === '') {
                $payload['next_checkin_time'] = null;
            } elseif (preg_match('/^(\d{2}:\d{2}):\d{2}$/', $trimmedTime, $matches) === 1) {
                $payload['next_checkin_time'] = $matches[1];
            } else {
                $payload['next_checkin_time'] = $trimmedTime;
            }
        }

        if ($this->has('cadence_days') && $this->input('cadence_days') === '') {
            $payload['cadence_days'] = null;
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
            'cadence_enabled' => ['sometimes', 'boolean'],
            'cadence_mode' => ['sometimes', 'string', Rule::in(['circle_default', 'custom'])],
            'cadence_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
            'next_checkin_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'next_checkin_time' => ['sometimes', 'nullable', 'date_format:H:i'],
        ];
    }
}
