<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CheckinEmailLog extends Model
{
    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const KIND_WEEKLY_DIGEST = 'weekly_digest';

    public const KIND_DAY_OF = 'day_of';

    public const KIND_ONE_HOUR = '1_hour';

    public const KIND_FIFTEEN_MINS = '15_mins';

    public const KIND_MANUAL_DIGEST = 'manual_digest';

    public const KIND_MANUAL = 'manual';

    protected $fillable = [
        'contact_id',
        'kind',
        'period_key',
        'dedup_key',
        'recipient_email',
        'status',
        'sent_at',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}

