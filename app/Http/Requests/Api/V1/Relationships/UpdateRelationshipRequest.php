<?php

namespace App\Http\Requests\Api\V1\Relationships;

class UpdateRelationshipRequest extends StoreRelationshipRequest
{
    protected function isUpdate(): bool
    {
        return true;
    }
}
