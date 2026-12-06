<?php

namespace App\Http\Requests\Api\V1\Relationships;

class UpdateRelationshipTypeRequest extends StoreRelationshipTypeRequest
{
    protected function isUpdate(): bool
    {
        return true;
    }
}
