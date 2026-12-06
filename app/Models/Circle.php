<?php

namespace App\Models;

use App\Models\Concerns\HasUniqueSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Circle extends Model
{
    use HasUniqueSlug;

    protected $fillable = [
        'name',
        'slug',
        'color',
        'cadence_days',
        'description',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'cadence_days' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'circle_contact');
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'color' => $this->color,
            'cadence_days' => $this->cadence_days,
            'description' => $this->description,
            'sort_order' => (int) $this->sort_order,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
