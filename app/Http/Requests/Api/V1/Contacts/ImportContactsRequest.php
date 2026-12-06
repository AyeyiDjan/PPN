<?php

namespace App\Http\Requests\Api\V1\Contacts;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ImportContactsRequest extends FormRequest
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
            'import_file' => [
                'required',
                'file',
                'max:10240',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        $fail('Please upload a valid .xlsx, .csv, or .vcf file.');

                        return;
                    }

                    $extension = strtolower((string) $value->getClientOriginalExtension());
                    if (! in_array($extension, ['xlsx', 'csv', 'vcf'], true)) {
                        $fail('The import file must be an .xlsx, .csv, or .vcf file.');
                    }
                },
            ],
            'default_circle_id' => ['nullable', 'integer', 'exists:circles,id'],
            'default_tag_id' => ['nullable', 'integer', 'exists:tags,id'],
            'duplicate_mode' => ['nullable', 'string', 'in:skip,allow,update'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'import_file.required' => 'Please choose a completed .xlsx, .csv, or .vcf file to import.',
            'import_file.max' => 'The import file must not exceed 10 MB.',
        ];
    }
}
