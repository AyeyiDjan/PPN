<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Interaction extends Model
{
    public const TYPES = [
        'Call',
        'Meeting',
        'WhatsApp / Message',
        'Email',
        'Favor',
        'Gift Idea',
        'Life Update',
        'General Note',
    ];

    protected $fillable = [
        'contact_id',
        'type',
        'occurred_at',
        'summary',
        'notes',
        'followup_date',
        'followup_note',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'followup_date' => 'date:Y-m-d',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        $contact = $this->relationLoaded('contact') ? $this->contact : $this->contact()->first();

        return [
            'id' => $this->id,
            'contact_id' => $this->contact_id,
            'type' => $this->type,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'occurred_at_input' => $this->occurred_at?->format('Y-m-d H:i'),
            'summary' => $this->summary,
            'notes' => $this->notes,
            'followup_date' => $this->followup_date?->format('Y-m-d'),
            'followup_note' => $this->followup_note,
            'contact' => $contact ? [
                'id' => $contact->id,
                'full_name' => $contact->full_name,
                'nickname' => $contact->nickname,
                'photo_url' => $contact->photoUrl(),
                'company' => $contact->company,
                'job_title' => $contact->job_title,
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
