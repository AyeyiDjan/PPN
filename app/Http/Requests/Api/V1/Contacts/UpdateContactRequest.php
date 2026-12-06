<?php

namespace App\Http\Requests\Api\V1\Contacts;

class UpdateContactRequest extends StoreContactRequest
{
    /**
     * @return list<string>
     */
    protected function fullNameRules(): array
    {
        return ['sometimes', 'required', 'string', 'max:150'];
    }
}
