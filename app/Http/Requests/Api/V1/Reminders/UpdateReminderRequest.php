<?php

namespace App\Http\Requests\Api\V1\Reminders;

class UpdateReminderRequest extends StoreReminderRequest
{
    protected function isUpdate(): bool
    {
        return true;
    }
}
