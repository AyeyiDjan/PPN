<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactPhone extends Model
{
    protected $fillable = [
        'contact_id',
        'type',
        'number',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function telUrl(): ?string
    {
        $sanitized = preg_replace('/[^\d+]/', '', $this->number) ?? '';

        return $sanitized !== '' ? 'tel:'.$sanitized : null;
    }

    public function whatsappUrl(): ?string
    {
        if (! in_array(strtolower($this->type), ['whatsapp', 'mobile'], true)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $this->number) ?? '';

        return $digits !== '' ? 'https://wa.me/'.$digits : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'number' => $this->number,
            'is_primary' => (bool) $this->is_primary,
            'tel_url' => $this->telUrl(),
            'whatsapp_url' => $this->whatsappUrl(),
        ];
    }
}
