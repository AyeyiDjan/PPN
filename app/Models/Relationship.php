<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Relationship extends Model
{
    protected $fillable = [
        'is_owner_link',
        'from_contact_id',
        'to_contact_id',
        'relationship_type_id',
        'category',
        'label',
        'reciprocal',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'is_owner_link' => 'boolean',
            'from_contact_id' => 'integer',
            'to_contact_id' => 'integer',
            'relationship_type_id' => 'integer',
        ];
    }

    public function fromContact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'from_contact_id');
    }

    public function toContact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'to_contact_id');
    }

    public function relationshipType(): BelongsTo
    {
        return $this->belongsTo(RelationshipType::class);
    }

    /**
     * Format this relationship into the exact graph edge object consumed by ppn-network.js.
     *
     * @return array<string, mixed>
     */
    public function toGraphEdgeArray(): array
    {
        if ($this->is_owner_link) {
            return [
                'id' => 'owner-'.$this->id,
                'relationship_id' => $this->id,
                'contact_id' => $this->to_contact_id,
                'relationship_type_id' => $this->relationship_type_id,
                'category' => $this->category,
                'label' => $this->label,
                'reciprocal' => $this->reciprocal,
                'note' => $this->note ?? '',
            ];
        }

        return [
            'id' => $this->id,
            'from' => $this->from_contact_id,
            'to' => $this->to_contact_id,
            'relationship_type_id' => $this->relationship_type_id,
            'category' => $this->category,
            'label' => $this->label,
            'reciprocal' => $this->reciprocal,
            'note' => $this->note ?? '',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $ownerMeta
     * @return array<string, mixed>
     */
    public function toApiArray(?array $ownerMeta = null): array
    {
        $fromSummary = null;
        if ($this->is_owner_link) {
            $fromSummary = [
                'id' => 'owner',
                'is_owner' => true,
                'full_name' => $ownerMeta['name'] ?? config('ppn.owner.name', 'Owner'),
                'photo_url' => $ownerMeta['avatar'] ?? null,
                'circle' => 'Owner',
            ];
        } elseif ($this->relationLoaded('fromContact') && $this->fromContact !== null) {
            $fromSummary = $this->formatContactMini($this->fromContact);
        }

        $toSummary = null;
        if ($this->relationLoaded('toContact') && $this->toContact !== null) {
            $toSummary = $this->formatContactMini($this->toContact);
        }

        return [
            'id' => $this->id,
            'is_owner_link' => (bool) $this->is_owner_link,
            'from' => $this->is_owner_link ? 'owner' : $this->from_contact_id,
            'to' => $this->to_contact_id,
            'relationship_type_id' => $this->relationship_type_id,
            'category' => $this->category,
            'label' => $this->label,
            'reciprocal' => $this->reciprocal,
            'note' => $this->note,
            'from_contact' => $fromSummary,
            'to_contact' => $toSummary,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatContactMini(Contact $contact): array
    {
        $firstCircle = $contact->relationLoaded('circles') ? $contact->circles->first()?->name : null;

        return [
            'id' => $contact->id,
            'is_owner' => false,
            'full_name' => $contact->full_name,
            'nickname' => $contact->nickname,
            'photo_url' => $contact->photoUrl(),
            'company' => $contact->company,
            'job_title' => $contact->job_title,
            'circle' => $firstCircle,
        ];
    }
}
