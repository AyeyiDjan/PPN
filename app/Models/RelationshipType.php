<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RelationshipType extends Model
{
    public const CATEGORIES = [
        'Family',
        'Professional',
        'Social',
        'Custom',
    ];

    /**
     * Built-in bidirectional relationship types matching the UI catalog.
     *
     * @var list<array{category: string, forward_label: string, reciprocal_label: string}>
     */
    public const DEFAULT_TYPES = [
        // Family
        ['category' => 'Family', 'forward_label' => 'Parent', 'reciprocal_label' => 'Child'],
        ['category' => 'Family', 'forward_label' => 'Child', 'reciprocal_label' => 'Parent'],
        ['category' => 'Family', 'forward_label' => 'Sibling', 'reciprocal_label' => 'Sibling'],
        ['category' => 'Family', 'forward_label' => 'Spouse / Partner', 'reciprocal_label' => 'Spouse / Partner'],
        ['category' => 'Family', 'forward_label' => 'Cousin', 'reciprocal_label' => 'Cousin'],
        ['category' => 'Family', 'forward_label' => 'Aunt / Uncle', 'reciprocal_label' => 'Niece / Nephew'],
        ['category' => 'Family', 'forward_label' => 'Niece / Nephew', 'reciprocal_label' => 'Aunt / Uncle'],
        ['category' => 'Family', 'forward_label' => 'Grandparent', 'reciprocal_label' => 'Grandchild'],
        ['category' => 'Family', 'forward_label' => 'Grandchild', 'reciprocal_label' => 'Grandparent'],
        ['category' => 'Family', 'forward_label' => 'In-Law', 'reciprocal_label' => 'In-Law'],

        // Professional
        ['category' => 'Professional', 'forward_label' => 'Manager', 'reciprocal_label' => 'Direct Report'],
        ['category' => 'Professional', 'forward_label' => 'Direct Report', 'reciprocal_label' => 'Manager'],
        ['category' => 'Professional', 'forward_label' => 'Colleague', 'reciprocal_label' => 'Colleague'],
        ['category' => 'Professional', 'forward_label' => 'Co-Founder', 'reciprocal_label' => 'Co-Founder'],
        ['category' => 'Professional', 'forward_label' => 'Client', 'reciprocal_label' => 'Vendor'],
        ['category' => 'Professional', 'forward_label' => 'Vendor', 'reciprocal_label' => 'Client'],
        ['category' => 'Professional', 'forward_label' => 'Mentor', 'reciprocal_label' => 'Mentee'],
        ['category' => 'Professional', 'forward_label' => 'Mentee', 'reciprocal_label' => 'Mentor'],
        ['category' => 'Professional', 'forward_label' => 'Business Partner', 'reciprocal_label' => 'Business Partner'],

        // Social
        ['category' => 'Social', 'forward_label' => 'Friend', 'reciprocal_label' => 'Friend'],
        ['category' => 'Social', 'forward_label' => 'Close Friend', 'reciprocal_label' => 'Close Friend'],
        ['category' => 'Social', 'forward_label' => 'Roommate', 'reciprocal_label' => 'Roommate'],
        ['category' => 'Social', 'forward_label' => 'Neighbor', 'reciprocal_label' => 'Neighbor'],
        ['category' => 'Social', 'forward_label' => 'Introduced By', 'reciprocal_label' => 'Referred By'],
        ['category' => 'Social', 'forward_label' => 'Referred By', 'reciprocal_label' => 'Introduced By'],
    ];

    protected $fillable = [
        'category',
        'forward_label',
        'reciprocal_label',
        'is_system',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function relationships(): HasMany
    {
        return $this->hasMany(Relationship::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category,
            'forward_label' => $this->forward_label,
            'reciprocal_label' => $this->reciprocal_label,
            'is_system' => (bool) $this->is_system,
            'sort_order' => (int) $this->sort_order,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
