<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactAddress extends Model
{
    protected $fillable = [
        'contact_id',
        'label',
        'street',
        'city',
        'state',
        'country',
        'postal_code',
    ];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function formatted(): string
    {
        $parts = array_filter(
            [$this->street, $this->city, $this->state, $this->country, $this->postal_code],
            static fn (?string $value): bool => $value !== null && trim($value) !== ''
        );

        return implode(', ', array_values($parts));
    }

    public function mapUrl(): ?string
    {
        $formatted = $this->formatted();

        return $formatted !== '' ? 'https://maps.google.com/?q='.rawurlencode($formatted) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'street' => $this->street,
            'city' => $this->city,
            'state' => $this->state,
            'country' => $this->country,
            'postal_code' => $this->postal_code,
            'formatted' => $this->formatted(),
            'map_url' => $this->mapUrl(),
        ];
    }
}
