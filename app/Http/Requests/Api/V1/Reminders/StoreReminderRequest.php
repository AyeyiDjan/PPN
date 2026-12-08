<?php

namespace App\Http\Requests\Api\V1\Reminders;

use App\Models\Reminder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payload = [];

        foreach (['type', 'title', 'remind_date', 'recurrence', 'status'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $payload[$field] = trim($this->input($field));
            }
        }

        if ($this->has('recurrence') && ($payload['recurrence'] ?? $this->input('recurrence')) === '') {
            $payload['recurrence'] = 'none';
        }

        if ($this->has('remind_time') && is_string($this->input('remind_time'))) {
            $trimmedTime = trim($this->input('remind_time'));
            if ($trimmedTime === '') {
                $payload['remind_time'] = null;
            } elseif (preg_match('/^(\d{2}:\d{2}):\d{2}$/', $trimmedTime, $matches) === 1) {
                $payload['remind_time'] = $matches[1];
            } else {
                $payload['remind_time'] = $trimmedTime;
            }
        }

        if ($this->has('notes') && is_string($this->input('notes'))) {
            $trimmedNotes = trim($this->input('notes'));
            $payload['notes'] = $trimmedNotes === '' ? null : $trimmedNotes;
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
            'type' => array_merge($prefix, ['required', 'string', Rule::in(Reminder::TYPES)]),
            'title' => array_merge($prefix, ['required', 'string', 'max:255']),
            'remind_date' => array_merge($prefix, ['required', 'date_format:Y-m-d']),
            'remind_time' => ['sometimes', 'nullable', 'regex:/^\d{2}:\d{2}$/'],
            'recurrence' => ['sometimes', 'string', Rule::in(Reminder::RECURRENCES)],
            'lead_times' => ['sometimes', 'nullable', 'array'],
            'lead_times.*' => ['string', Rule::in(Reminder::LEAD_TIMES)],
            'channels' => ['sometimes', 'nullable', 'array'],
            'channels.*' => ['string', Rule::in(Reminder::CHANNELS)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'string', Rule::in(Reminder::STATUSES)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $existing = $this->isUpdate() ? $this->route('reminder') : null;

                $channels = $this->has('channels')
                    ? array_values((array) ($this->input('channels') ?? []))
                    : ($existing instanceof Reminder
                        ? (is_array($existing->channels) ? array_values($existing->channels) : [])
                        : ['in_app', 'ical']);

                $leadTimes = $this->has('lead_times')
                    ? array_values((array) ($this->input('lead_times') ?? []))
                    : ($existing instanceof Reminder
                        ? (is_array($existing->lead_times) ? array_values($existing->lead_times) : [])
                        : ['7_days', '1_day', 'day_of', '1_hour', '15_mins']);

                if (in_array('email', $channels, true) && $leadTimes === []) {
                    $validator->errors()->add(
                        'lead_times',
                        'Select at least one lead time when Email Digest is enabled.'
                    );

                    return;
                }

                $remindTime = $this->has('remind_time')
                    ? $this->input('remind_time')
                    : ($existing instanceof Reminder ? $existing->remind_time : null);

                $minuteLeadTimes = array_keys(Reminder::LEAD_TIME_MINUTES);
                $onlyTimedLeadTimes = $leadTimes !== []
                    && array_diff($leadTimes, $minuteLeadTimes) === [];

                if (
                    in_array('email', $channels, true)
                    && $onlyTimedLeadTimes
                    && (! is_string($remindTime) || trim($remindTime) === '')
                ) {
                    $validator->errors()->add(
                        'remind_time',
                        'Please set a reminder time when using only "1 hour before" or "15 minutes before" lead times.'
                    );
                }
            },
        ];
    }

    protected function isUpdate(): bool
    {
        return false;
    }
}
