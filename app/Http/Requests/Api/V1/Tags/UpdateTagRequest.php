<?php

namespace App\Http\Requests\Api\V1\Tags;

class UpdateTagRequest extends StoreTagRequest
{
    protected function ignoreTagId(): ?int
    {
        $tag = $this->route('tag');

        return is_object($tag) ? $tag->id : (is_numeric($tag) ? (int) $tag : null);
    }
}
