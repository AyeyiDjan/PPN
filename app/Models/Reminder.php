<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reminder extends Model
{
    public const TYPES = [
        'One-Time Follow-Up',
        'Birthday',
        'Anniversary',
        'Custom Milestone',
    ];

    public const RECURRENCES = [
        'none',
        'yearly',
        'monthly',
        'quarterly',
    ];

    public const LEAD_TIMES = [
        '7_days',
        '1_day',
        'day_of',
    ];

    public const CHANNELS = [
        'in_app',
        'ical',
        'email',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_DISMISSED = 'dismissed';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_COMPLETED,
        self::STATUS_DISMISSED,
    ];

    protected $fillable = [
        'contact_id',
        'type',
        'title',
        'remind_date',
        'remind_time',
        'recurrence',
        'lead_times',
        'channels',
        'notes',
        'status',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'remind_date' => 'date:Y-m-d',
            'lead_times' => 'array',
            'channels' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * Serialize reminder with nested contact summary for API responses.
     *
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        $contact = $this->relationLoaded('contact') ? $this->contact : $this->contact()->with('circles')->first();

        return [
            'id' => $this->id,
            'contact_id' => $this->contact_id,
            'type' => $this->type,
            'title' => $this->title,
            'remind_date' => $this->remind_date?->format('Y-m-d'),
            'remind_time' => $this->remind_time,
            'recurrence' => $this->recurrence ?: 'none',
            'lead_times' => is_array($this->lead_times) ? array_values($this->lead_times) : [],
            'channels' => is_array($this->channels) ? array_values($this->channels) : [],
            'notes' => $this->notes,
            'status' => $this->status ?: self::STATUS_PENDING,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'contact' => $contact ? [
                'id' => $contact->id,
                'full_name' => $contact->full_name,
                'nickname' => $contact->nickname,
                'photo_url' => $contact->photoUrl(),
                'company' => $contact->company,
                'job_title' => $contact->job_title,
                'circles' => $contact->relationLoaded('circles')
                    ? $contact->circles->map(static fn (Circle $circle): array => [
                        'id' => $circle->id,
                        'name' => $circle->name,
                        'color' => $circle->color,
                    ])->values()->all()
                    : [],
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
