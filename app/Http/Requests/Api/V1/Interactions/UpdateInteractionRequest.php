<?php

namespace App\Http\Requests\Api\V1\Interactions;

class UpdateInteractionRequest extends StoreInteractionRequest
{
    protected function isUpdate(): bool
    {
        return true;
    }
}
