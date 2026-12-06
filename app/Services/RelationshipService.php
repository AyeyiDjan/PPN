<?php

namespace App\Services;

use App\Models\Relationship;
use App\Models\RelationshipType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RelationshipService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, RelationshipType>
     */
    public function listTypes(array $filters = []): Collection
    {
        $query = RelationshipType::query();

        $category = trim((string) ($filters['category'] ?? ''));
        if ($category !== '') {
            $query->where('category', $category);
        }

        if (array_key_exists('custom_only', $filters) && $filters['custom_only'] !== '' && $filters['custom_only'] !== null) {
            $customOnly = filter_var($filters['custom_only'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($customOnly === true) {
                $query->where('is_system', false);
            } elseif ($customOnly === false) {
                $query->where('is_system', true);
            }
        }

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('forward_label', 'like', $like)
                    ->orWhere('reciprocal_label', 'like', $like)
                    ->orWhere('category', 'like', $like);
            });
        }

        $categoryOrder = array_flip(RelationshipType::CATEGORIES);

        return $query
            ->orderBy('sort_order')
            ->orderBy('forward_label')
            ->get()
            ->sortBy(static function (RelationshipType $type) use ($categoryOrder): string {
                $catRank = $categoryOrder[$type->category] ?? 99;

                return sprintf('%02d-%05d-%s', $catRank, $type->sort_order, mb_strtolower($type->forward_label));
            })
            ->values();
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function groupedTypes(): array
    {
        $grouped = [];
        $types = $this->listTypes();

        foreach (RelationshipType::CATEGORIES as $category) {
            $items = $types
                ->where('category', $category)
                ->map(static fn (RelationshipType $type): array => $type->toApiArray())
                ->values()
                ->all();

            if ($items !== [] || $category !== 'Custom') {
                $grouped[$category] = $items;
            }
        }

        return $grouped;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createType(array $data): RelationshipType
    {
        $forwardLabel = trim((string) $data['forward_label']);
        $reciprocalLabel = trim((string) $data['reciprocal_label']);
        $category = (string) ($data['category'] ?? 'Custom');

        $this->assertUniqueForwardLabel($forwardLabel);

        $nextOrder = (int) RelationshipType::query()->max('sort_order') + 1;

        return RelationshipType::query()->create([
            'category' => $category,
            'forward_label' => $forwardLabel,
            'reciprocal_label' => $reciprocalLabel !== '' ? $reciprocalLabel : $forwardLabel,
            'is_system' => false,
            'sort_order' => $nextOrder,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateType(RelationshipType $type, array $data): RelationshipType
    {
        abort_if($type->is_system, 403, 'Built-in system relationship types cannot be modified.');

        $forwardLabel = array_key_exists('forward_label', $data)
            ? trim((string) $data['forward_label'])
            : $type->forward_label;

        $reciprocalLabel = array_key_exists('reciprocal_label', $data)
            ? trim((string) $data['reciprocal_label'])
            : $type->reciprocal_label;

        $category = array_key_exists('category', $data)
            ? (string) $data['category']
            : $type->category;

        $this->assertUniqueForwardLabel($forwardLabel, $type->id);

        $type->forceFill([
            'category' => $category,
            'forward_label' => $forwardLabel,
            'reciprocal_label' => $reciprocalLabel !== '' ? $reciprocalLabel : $forwardLabel,
        ])->save();

        return $type->fresh();
    }

    public function deleteType(RelationshipType $type): void
    {
        abort_if($type->is_system, 403, 'Built-in system relationship types cannot be deleted.');

        $type->delete();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Relationship>
     */
    public function listRelationships(array $filters = []): Collection
    {
        $query = Relationship::query()->with(['fromContact.circles', 'toContact.circles', 'relationshipType']);

        if (array_key_exists('include_owner', $filters) && $filters['include_owner'] !== '' && $filters['include_owner'] !== null) {
            $includeOwner = filter_var($filters['include_owner'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($includeOwner === false) {
                $query->where('is_owner_link', false);
            }
        }

        $category = trim((string) ($filters['category'] ?? ''));
        if ($category !== '') {
            $query->where('category', $category);
        }

        $contactId = $filters['contact_id'] ?? null;
        if ($contactId !== null && $contactId !== '') {
            if ((string) $contactId === 'owner') {
                $query->where('is_owner_link', true);
            } elseif (is_numeric($contactId) && (int) $contactId > 0) {
                $id = (int) $contactId;
                $query->where(static function ($inner) use ($id): void {
                    $inner->where('from_contact_id', $id)
                        ->orWhere('to_contact_id', $id);
                });
            }
        }

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($outer) use ($like): void {
                $outer->where('label', 'like', $like)
                    ->orWhere('reciprocal', 'like', $like)
                    ->orWhere('category', 'like', $like)
                    ->orWhere('note', 'like', $like)
                    ->orWhereHas('fromContact', static function ($q) use ($like): void {
                        $q->where('full_name', 'like', $like)
                            ->orWhere('nickname', 'like', $like);
                    })
                    ->orWhereHas('toContact', static function ($q) use ($like): void {
                        $q->where('full_name', 'like', $like)
                            ->orWhere('nickname', 'like', $like);
                    });
            });
        }

        return $query->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Relationship
    {
        return DB::transaction(function () use ($data): Relationship {
            $resolved = $this->resolvePayload($data);

            $this->assertNoDuplicate(
                $resolved['is_owner_link'],
                $resolved['from_contact_id'],
                $resolved['to_contact_id'],
                $resolved['label'],
                $resolved['reciprocal']
            );

            $relationship = Relationship::query()->create($resolved);

            return $relationship->fresh(['fromContact.circles', 'toContact.circles', 'relationshipType']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Relationship $relationship, array $data): Relationship
    {
        return DB::transaction(function () use ($relationship, $data): Relationship {
            $merged = $this->mergeWithExisting($relationship, $data);
            $resolved = $this->resolvePayload($merged, $relationship);

            $this->assertNoDuplicate(
                $resolved['is_owner_link'],
                $resolved['from_contact_id'],
                $resolved['to_contact_id'],
                $resolved['label'],
                $resolved['reciprocal'],
                $relationship->id
            );

            $relationship->forceFill($resolved)->save();

            return $relationship->fresh(['fromContact.circles', 'toContact.circles', 'relationshipType']);
        });
    }

    public function delete(Relationship $relationship): void
    {
        $relationship->delete();
    }

    private function assertUniqueForwardLabel(string $forwardLabel, ?int $ignoreId = null): void
    {
        $query = RelationshipType::query()
            ->whereRaw('LOWER(forward_label) = ?', [mb_strtolower($forwardLabel)]);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'forward_label' => ['A relationship type with this forward label already exists.'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mergeWithExisting(Relationship $relationship, array $data): array
    {
        $merged = $data;

        if (! array_key_exists('from', $merged)) {
            $merged['from'] = $relationship->is_owner_link ? 'owner' : $relationship->from_contact_id;
        }

        if (! array_key_exists('to', $merged)) {
            $merged['to'] = $relationship->to_contact_id;
        }

        $hasTypeUpdate = array_key_exists('relationship_type_id', $merged)
            || array_key_exists('relationship_type', $merged)
            || array_key_exists('label', $merged)
            || array_key_exists('reciprocal', $merged);

        if (! $hasTypeUpdate) {
            $merged['__preserve_type'] = true;
        }

        if (! array_key_exists('note', $merged)) {
            $merged['note'] = $relationship->note;
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *   is_owner_link: bool,
     *   from_contact_id: ?int,
     *   to_contact_id: int,
     *   relationship_type_id: ?int,
     *   category: string,
     *   label: string,
     *   reciprocal: string,
     *   note: ?string
     * }
     */
    private function resolvePayload(array $data, ?Relationship $existing = null): array
    {
        $rawFrom = $data['from'];
        $rawTo = $data['to'];

        $fromKey = (string) $rawFrom === 'owner' ? 'owner' : (string) ((int) $rawFrom);
        $toKey = (string) $rawTo === 'owner' ? 'owner' : (string) ((int) $rawTo);

        if ($fromKey === $toKey) {
            throw ValidationException::withMessages([
                'to' => ['Select two different people to create a relationship link.'],
            ]);
        }

        if (! empty($data['__preserve_type']) && $existing !== null) {
            $typeId = $existing->relationship_type_id;
            $category = (string) ($data['category'] ?? $existing->category);
            $label = $existing->label;
            $reciprocal = $existing->reciprocal;
        } else {
            [$typeId, $category, $label, $reciprocal] = $this->resolveTypeAndLabels($data, $existing);
        }

        $isOwnerLink = false;
        $fromContactId = null;
        $toContactId = 0;

        if ($fromKey === 'owner') {
            $isOwnerLink = true;
            $toContactId = (int) $rawTo;
        } elseif ($toKey === 'owner') {
            // Normalize owner links so owner is always the "from" node, flipping label <-> reciprocal.
            $isOwnerLink = true;
            $toContactId = (int) $rawFrom;
            [$label, $reciprocal] = [$reciprocal, $label];

            if ($typeId !== null) {
                $swappedType = RelationshipType::query()
                    ->whereRaw('LOWER(forward_label) = ?', [mb_strtolower($label)])
                    ->whereRaw('LOWER(reciprocal_label) = ?', [mb_strtolower($reciprocal)])
                    ->first();
                $typeId = $swappedType?->id;
            }
        } else {
            $fromContactId = (int) $rawFrom;
            $toContactId = (int) $rawTo;
        }

        $note = array_key_exists('note', $data) && $data['note'] !== null
            ? trim((string) $data['note'])
            : null;
        if ($note === '') {
            $note = null;
        }

        return [
            'is_owner_link' => $isOwnerLink,
            'from_contact_id' => $fromContactId,
            'to_contact_id' => $toContactId,
            'relationship_type_id' => $typeId,
            'category' => $category,
            'label' => $label,
            'reciprocal' => $reciprocal,
            'note' => $note,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: ?int, 1: string, 2: string, 3: string}
     */
    private function resolveTypeAndLabels(array $data, ?Relationship $existing = null): array
    {
        $typeId = $data['relationship_type_id'] ?? null;
        $typeName = isset($data['relationship_type']) ? trim((string) $data['relationship_type']) : null;

        if ($typeId !== null && $typeId !== '') {
            /** @var RelationshipType|null $catalogType */
            $catalogType = RelationshipType::query()->find((int) $typeId);
            if ($catalogType !== null) {
                $label = isset($data['label']) && trim((string) $data['label']) !== ''
                    ? trim((string) $data['label'])
                    : $catalogType->forward_label;
                $reciprocal = isset($data['reciprocal']) && trim((string) $data['reciprocal']) !== ''
                    ? trim((string) $data['reciprocal'])
                    : $catalogType->reciprocal_label;
                $category = isset($data['category']) && trim((string) $data['category']) !== ''
                    ? trim((string) $data['category'])
                    : $catalogType->category;

                return [$catalogType->id, $category, $label, $reciprocal];
            }
        }

        if ($typeName !== null && $typeName !== '' && $typeName !== '__custom__') {
            /** @var RelationshipType|null $catalogType */
            $catalogType = RelationshipType::query()
                ->whereRaw('LOWER(forward_label) = ?', [mb_strtolower($typeName)])
                ->first();

            if ($catalogType !== null) {
                $label = isset($data['label']) && trim((string) $data['label']) !== ''
                    ? trim((string) $data['label'])
                    : $catalogType->forward_label;
                $reciprocal = isset($data['reciprocal']) && trim((string) $data['reciprocal']) !== ''
                    ? trim((string) $data['reciprocal'])
                    : $catalogType->reciprocal_label;
                $category = isset($data['category']) && trim((string) $data['category']) !== ''
                    ? trim((string) $data['category'])
                    : $catalogType->category;

                return [$catalogType->id, $category, $label, $reciprocal];
            }

            // Fallback if a label was passed directly in relationship_type without catalog match
            if (empty($data['label'])) {
                $data['label'] = $typeName;
            }
        }

        $label = trim((string) ($data['label'] ?? ($existing?->label ?? '')));
        if ($label === '') {
            throw ValidationException::withMessages([
                'label' => ['Please provide a forward relationship label.'],
            ]);
        }

        $reciprocal = trim((string) ($data['reciprocal'] ?? ''));
        if ($reciprocal === '') {
            $reciprocal = $existing && empty($data['label']) ? $existing->reciprocal : $label;
        }

        $category = trim((string) ($data['category'] ?? ''));
        if ($category === '') {
            $category = 'Custom';
        }

        return [null, $category, $label, $reciprocal];
    }

    private function assertNoDuplicate(
        bool $isOwnerLink,
        ?int $fromContactId,
        int $toContactId,
        string $label,
        string $reciprocal,
        ?int $ignoreId = null
    ): void {
        $lowerLabel = mb_strtolower($label);
        $lowerReciprocal = mb_strtolower($reciprocal);

        $query = Relationship::query();
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($isOwnerLink) {
            $exists = $query
                ->where('is_owner_link', true)
                ->where('to_contact_id', $toContactId)
                ->whereRaw('LOWER(label) = ?', [$lowerLabel])
                ->exists();
        } else {
            $exists = $query
                ->where('is_owner_link', false)
                ->where(function ($outer) use ($fromContactId, $toContactId, $lowerLabel, $lowerReciprocal): void {
                    $outer->where(function ($sameDir) use ($fromContactId, $toContactId, $lowerLabel): void {
                        $sameDir->where('from_contact_id', $fromContactId)
                            ->where('to_contact_id', $toContactId)
                            ->whereRaw('LOWER(label) = ?', [$lowerLabel]);
                    })->orWhere(function ($reverseDir) use ($fromContactId, $toContactId, $lowerLabel, $lowerReciprocal): void {
                        $reverseDir->where('from_contact_id', $toContactId)
                            ->where('to_contact_id', $fromContactId)
                            ->whereRaw('LOWER(label) = ?', [$lowerReciprocal])
                            ->whereRaw('LOWER(reciprocal) = ?', [$lowerLabel]);
                    });
                })
                ->exists();
        }

        if ($exists) {
            throw ValidationException::withMessages([
                'relationship_type' => ['This relationship link already exists between these two people.'],
            ]);
        }
    }
}
