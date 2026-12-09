<?php

namespace App\Http\Requests\Api\V1\Contacts;

use Illuminate\Foundation\Http\FormRequest;

class StoreContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payload = [];

        if ($this->has('full_name') && is_string($this->input('full_name'))) {
            $payload['full_name'] = trim($this->input('full_name'));
        }

        $nullableStrings = [
            'nickname',
            'photo_url',
            'gender',
            'company',
            'job_title',
            'birthday',
            'anniversary',
            'bio',
            'cadence_mode',
            'cadence_days',
            'next_checkin_date',
        ];

        foreach ($nullableStrings as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $payload[$field] = $trimmed === '' ? null : $trimmed;
            }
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

        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $socialRules = ['sometimes', 'nullable', 'array'];
        $socials = $this->input('socials');

        $rules = [
            'full_name' => $this->fullNameRules(),
            'nickname' => ['sometimes', 'nullable', 'string', 'max:100'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:40'],
            'company' => ['sometimes', 'nullable', 'string', 'max:150'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:150'],
            'birthday' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'anniversary' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'cadence_enabled' => ['sometimes', 'boolean'],
            'cadence_mode' => ['sometimes', 'nullable', 'string', 'in:circle_default,custom'],
            'cadence_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
            'next_checkin_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'next_checkin_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'is_favorite' => ['sometimes', 'boolean'],
            'remove_photo' => ['sometimes', 'boolean'],
            'photo_url' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            'photo' => ['sometimes', 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],

            'phones' => ['sometimes', 'nullable', 'array'],
            'phones.*.type' => ['nullable', 'string', 'max:30'],
            'phones.*.number' => ['nullable', 'string', 'max:50'],
            'phones.*.is_primary' => ['sometimes', 'boolean'],

            'emails' => ['sometimes', 'nullable', 'array'],
            'emails.*.type' => ['nullable', 'string', 'max:30'],
            'emails.*.address' => ['nullable', 'email', 'max:255'],
            'emails.*.is_primary' => ['sometimes', 'boolean'],

            'addresses' => ['sometimes', 'nullable', 'array'],
            'addresses.*.label' => ['nullable', 'string', 'max:30'],
            'addresses.*.street' => ['nullable', 'string', 'max:255'],
            'addresses.*.city' => ['nullable', 'string', 'max:120'],
            'addresses.*.state' => ['nullable', 'string', 'max:120'],
            'addresses.*.country' => ['nullable', 'string', 'max:120'],
            'addresses.*.postal_code' => ['nullable', 'string', 'max:40'],

            'socials' => $socialRules,
            'extra_socials' => ['sometimes', 'nullable', 'array'],
            'extra_socials.*.platform' => ['nullable', 'string', 'max:50'],
            'extra_socials.*.url' => ['nullable', 'string', 'max:500', 'not_regex:/^\s*(javascript|data|vbscript):/i'],

            'custom_attributes' => ['sometimes', 'nullable', 'array'],
            'custom_attributes.*.name' => ['nullable', 'string', 'max:100'],
            'custom_attributes.*.value' => ['nullable', 'string', 'max:2000'],

            'circle_ids' => ['sometimes', 'nullable', 'array'],
            'circle_ids.*' => ['integer', 'exists:circles,id'],
            'circles' => ['sometimes', 'nullable', 'array'],

            'tag_ids' => ['sometimes', 'nullable', 'array'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'tags' => ['sometimes', 'nullable', 'array'],
        ];

        if (is_array($socials) && array_is_list($socials)) {
            $rules['socials.*.platform'] = ['nullable', 'string', 'max:50'];
            $rules['socials.*.url'] = ['nullable', 'string', 'max:500', 'not_regex:/^\s*(javascript|data|vbscript):/i'];
        } elseif (is_array($socials)) {
            $rules['socials.*'] = ['nullable', 'string', 'max:500', 'not_regex:/^\s*(javascript|data|vbscript):/i'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo_url.url' => 'Please enter a valid direct image URL starting with http:// or https:// (base64 data: links are not supported).',
            'photo_url.max' => 'The image URL must not exceed 2048 characters.',
        ];
    }

    /**
     * @return list<string>
     */
    protected function fullNameRules(): array
    {
        return ['required', 'string', 'max:150'];
    }
}
