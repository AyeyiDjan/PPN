<?php

namespace App\Http\Requests\Api\V1\Circles;

class UpdateCircleRequest extends StoreCircleRequest
{
    protected function ignoreCircleId(): ?int
    {
        $circle = $this->route('circle');

        return is_object($circle) ? $circle->id : (is_numeric($circle) ? (int) $circle : null);
    }
}
