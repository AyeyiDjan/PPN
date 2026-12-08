<?php

namespace App\Services;

use App\Models\Circle;
use App\Models\Contact;
use App\Models\ContactAddress;
use App\Models\ContactCustomAttribute;
use App\Models\Interaction;
use App\Models\Relationship;
use App\Models\Tag;

class GlobalSearchService
{
    /**
     * @var list<string>
     */
    private const GROUPS = [
        'all',
        'people',
        'interactions',
        'circles',
        'tags',
        'places',
        'relationships',
        'attributes',
    ];

    /**
     * @return array<string, mixed>
     */
    public function search(string $query, int $limit = 6, string $group = 'all', ?string $ownerName = null): array
    {
        $limit = max(1, min(50, $limit));
        $normalizedGroup = in_array($group, self::GROUPS, true) ? $group : 'all';
        $trimmed = trim($query);
        $resolvedOwnerName = trim((string) ($ownerName ?: config('ppn.owner.name', 'Owner')));

        if ($trimmed === '') {
            return $this->emptyQuerySnapshot($limit, $normalizedGroup);
        }

        $like = '%'.$trimmed.'%';

        $peopleQuery = Contact::query()
            ->with(['phones', 'emails', 'addresses', 'socials', 'customAttributes', 'circles', 'tags'])
            ->where(function ($outer) use ($like): void {
                $outer->where('full_name', 'like', $like)
                    ->orWhere('nickname', 'like', $like)
                    ->orWhere('company', 'like', $like)
                    ->orWhere('job_title', 'like', $like)
                    ->orWhere('bio', 'like', $like)
                    ->orWhereHas('phones', static fn ($q) => $q->where('number', 'like', $like))
                    ->orWhereHas('emails', static fn ($q) => $q->where('address', 'like', $like))
                    ->orWhereHas('addresses', static function ($q) use ($like): void {
                        $q->where('street', 'like', $like)
                            ->orWhere('city', 'like', $like)
                            ->orWhere('state', 'like', $like)
                            ->orWhere('country', 'like', $like)
                            ->orWhere('postal_code', 'like', $like);
                    })
                    ->orWhereHas('socials', static function ($q) use ($like): void {
                        $q->where('platform', 'like', $like)
                            ->orWhere('url', 'like', $like);
                    })
                    ->orWhereHas('customAttributes', static function ($q) use ($like): void {
                        $q->where('name', 'like', $like)
                            ->orWhere('value', 'like', $like);
                    })
                    ->orWhereHas('circles', static fn ($q) => $q->where('circles.name', 'like', $like))
                    ->orWhereHas('tags', static fn ($q) => $q->where('tags.name', 'like', $like));
            })
            ->orderByDesc('is_favorite')
            ->orderBy('full_name');

        $interactionsQuery = Interaction::query()
            ->with(['contact:id,full_name,nickname,company,job_title,photo_path,photo_url'])
            ->where(function ($outer) use ($like): void {
                $outer->where('summary', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhere('followup_note', 'like', $like)
                    ->orWhere('type', 'like', $like)
                    ->orWhereHas('contact', static function ($q) use ($like): void {
                        $q->where('full_name', 'like', $like)
                            ->orWhere('nickname', 'like', $like);
                    });
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

        $circlesQuery = Circle::query()
            ->withCount('contacts')
            ->where(function ($outer) use ($like): void {
                $outer->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like);
            })
            ->orderBy('sort_order')
            ->orderBy('name');

        $tagsQuery = Tag::query()
            ->withCount('contacts')
            ->where(function ($outer) use ($like): void {
                $outer->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like);
            })
            ->orderBy('name');

        $placesQuery = ContactAddress::query()
            ->with(['contact:id,full_name,nickname,company,photo_path,photo_url'])
            ->where(function ($outer) use ($like): void {
                $outer->where('street', 'like', $like)
                    ->orWhere('city', 'like', $like)
                    ->orWhere('state', 'like', $like)
                    ->orWhere('country', 'like', $like)
                    ->orWhere('postal_code', 'like', $like)
                    ->orWhere('label', 'like', $like);
            })
            ->orderBy('city')
            ->orderBy('country')
            ->orderBy('id');

        $relationshipsQuery = Relationship::query()
            ->with(['fromContact:id,full_name', 'toContact:id,full_name'])
            ->where(function ($outer) use ($like): void {
                $outer->where('label', 'like', $like)
                    ->orWhere('reciprocal', 'like', $like)
                    ->orWhere('category', 'like', $like)
                    ->orWhere('note', 'like', $like)
                    ->orWhereHas('fromContact', static fn ($q) => $q->where('full_name', 'like', $like))
                    ->orWhereHas('toContact', static fn ($q) => $q->where('full_name', 'like', $like));
            })
            ->orderByDesc('id');

        $attributesQuery = ContactCustomAttribute::query()
            ->with(['contact:id,full_name'])
            ->where(function ($outer) use ($like): void {
                $outer->where('name', 'like', $like)
                    ->orWhere('value', 'like', $like);
            })
            ->orderBy('name')
            ->orderBy('id');

        $counts = [
            'people' => (clone $peopleQuery)->count(),
            'interactions' => (clone $interactionsQuery)->count(),
            'circles' => (clone $circlesQuery)->count(),
            'tags' => (clone $tagsQuery)->count(),
            'places' => (clone $placesQuery)->count(),
            'relationships' => (clone $relationshipsQuery)->count(),
            'attributes' => (clone $attributesQuery)->count(),
        ];

        $shouldInclude = static fn (string $key): bool => $normalizedGroup === 'all' || $normalizedGroup === $key;

        $results = [
            'people' => $shouldInclude('people')
                ? $peopleQuery->limit($limit)->get()->map(fn (Contact $c): array => $this->formatPerson($c))->values()->all()
                : [],
            'interactions' => $shouldInclude('interactions')
                ? $interactionsQuery->limit($limit)->get()->map(fn (Interaction $i): array => $this->formatInteraction($i))->values()->all()
                : [],
            'circles' => $shouldInclude('circles')
                ? $circlesQuery->limit($limit)->get()->map(fn (Circle $c): array => $this->formatCircle($c))->values()->all()
                : [],
            'tags' => $shouldInclude('tags')
                ? $tagsQuery->limit($limit)->get()->map(fn (Tag $t): array => $this->formatTag($t))->values()->all()
                : [],
            'places' => $shouldInclude('places')
                ? $placesQuery->limit($limit)->get()->map(fn (ContactAddress $a): array => $this->formatPlace($a))->values()->all()
                : [],
            'relationships' => $shouldInclude('relationships')
                ? $relationshipsQuery->limit($limit)->get()->map(fn (Relationship $r): array => $this->formatRelationship($r, $resolvedOwnerName))->values()->all()
                : [],
            'attributes' => $shouldInclude('attributes')
                ? $attributesQuery->limit($limit)->get()->map(fn (ContactCustomAttribute $attr): array => $this->formatAttribute($attr))->values()->all()
                : [],
        ];

        return [
            'query' => $trimmed,
            'group' => $normalizedGroup,
            'is_empty_query' => false,
            'total' => array_sum($counts),
            'counts' => $counts,
            'results' => $results,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyQuerySnapshot(int $limit, string $group): array
    {
        $shouldInclude = static fn (string $key): bool => $group === 'all' || $group === $key;

        $people = $shouldInclude('people')
            ? Contact::query()
                ->with(['phones', 'emails', 'addresses', 'circles', 'tags'])
                ->orderByDesc('is_favorite')
                ->orderByDesc('updated_at')
                ->limit(min($limit, 4))
                ->get()
                ->map(fn (Contact $c): array => $this->formatPerson($c))
                ->values()
                ->all()
            : [];

        $interactions = $shouldInclude('interactions')
            ? Interaction::query()
                ->with(['contact:id,full_name,nickname,company,job_title,photo_path,photo_url'])
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit(min($limit, 3))
                ->get()
                ->map(fn (Interaction $i): array => $this->formatInteraction($i))
                ->values()
                ->all()
            : [];

        $circles = $shouldInclude('circles')
            ? Circle::query()
                ->withCount('contacts')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->limit(min($limit, 3))
                ->get()
                ->map(fn (Circle $c): array => $this->formatCircle($c))
                ->values()
                ->all()
            : [];

        $tags = $shouldInclude('tags')
            ? Tag::query()
                ->withCount('contacts')
                ->orderBy('name')
                ->limit(min($limit, 3))
                ->get()
                ->map(fn (Tag $t): array => $this->formatTag($t))
                ->values()
                ->all()
            : [];

        $counts = [
            'people' => count($people),
            'interactions' => count($interactions),
            'circles' => count($circles),
            'tags' => count($tags),
            'places' => 0,
            'relationships' => 0,
            'attributes' => 0,
        ];

        return [
            'query' => '',
            'group' => $group,
            'is_empty_query' => true,
            'total' => array_sum($counts),
            'counts' => $counts,
            'results' => [
                'people' => $people,
                'interactions' => $interactions,
                'circles' => $circles,
                'tags' => $tags,
                'places' => [],
                'relationships' => [],
                'attributes' => [],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPerson(Contact $contact): array
    {
        $summary = $contact->toSummaryArray();
        $summary['bio'] = $contact->bio;
        $summary['quick_actions'] = $contact->quickActions();
        $summary['url'] = '/contacts?q='.rawurlencode((string) $contact->full_name);
        $summary['edit_url'] = '/contacts/'.$contact->id.'/edit';

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatInteraction(Interaction $interaction): array
    {
        $contact = $interaction->contact;
        $searchTarget = $contact?->full_name ?: $interaction->summary;

        return [
            'id' => $interaction->id,
            'type' => $interaction->type,
            'summary' => $interaction->summary,
            'notes' => $interaction->notes,
            'occurred_at' => $interaction->occurred_at?->toIso8601String(),
            'occurred_at_label' => $interaction->occurred_at?->format('M j, Y · g:i A'),
            'followup_date' => $interaction->followup_date?->format('Y-m-d'),
            'followup_note' => $interaction->followup_note,
            'contact' => $contact ? [
                'id' => $contact->id,
                'full_name' => $contact->full_name,
                'photo_url' => $contact->photoUrl(),
            ] : null,
            'url' => '/interactions?q='.rawurlencode((string) $searchTarget),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCircle(Circle $circle): array
    {
        return [
            'id' => $circle->id,
            'name' => $circle->name,
            'slug' => $circle->slug,
            'color' => $circle->color,
            'cadence_days' => $circle->cadence_days,
            'description' => $circle->description,
            'contacts_count' => (int) ($circle->contacts_count ?? 0),
            'url' => '/contacts?circle_id='.$circle->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatTag(Tag $tag): array
    {
        return [
            'id' => $tag->id,
            'name' => $tag->name,
            'slug' => $tag->slug,
            'color' => $tag->color,
            'description' => $tag->description,
            'contacts_count' => (int) ($tag->contacts_count ?? 0),
            'url' => '/contacts?tag_id='.$tag->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPlace(ContactAddress $address): array
    {
        $formatted = $address->formatted();
        $searchTerm = $address->city ?: ($address->country ?: ($address->street ?: $formatted));
        $contact = $address->contact;

        return [
            'id' => $address->id,
            'label' => $address->label,
            'formatted' => $formatted,
            'street' => $address->street,
            'city' => $address->city,
            'state' => $address->state,
            'country' => $address->country,
            'postal_code' => $address->postal_code,
            'map_url' => $address->mapUrl(),
            'contact' => $contact ? [
                'id' => $contact->id,
                'full_name' => $contact->full_name,
            ] : null,
            'url' => '/contacts?q='.rawurlencode((string) $searchTerm),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRelationship(Relationship $relationship, string $ownerName): array
    {
        $fromName = $relationship->is_owner_link
            ? $ownerName
            : ($relationship->fromContact?->full_name ?? 'Unknown');
        $toName = $relationship->toContact?->full_name ?? 'Unknown';

        return [
            'id' => $relationship->id,
            'is_owner_link' => (bool) $relationship->is_owner_link,
            'category' => $relationship->category,
            'label' => $relationship->label,
            'reciprocal' => $relationship->reciprocal,
            'note' => $relationship->note,
            'from_name' => $fromName,
            'to_name' => $toName,
            'url' => '/network',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAttribute(ContactCustomAttribute $attribute): array
    {
        $contact = $attribute->contact;
        $searchTerm = $contact?->full_name ?: $attribute->value;

        return [
            'id' => $attribute->id,
            'name' => $attribute->name,
            'value' => $attribute->value,
            'contact' => $contact ? [
                'id' => $contact->id,
                'full_name' => $contact->full_name,
            ] : null,
            'url' => '/contacts?q='.rawurlencode((string) $searchTerm),
        ];
    }
}
