<?php

namespace App\Services;

use App\Models\Circle;
use App\Models\Contact;
use App\Models\ContactAddress;
use App\Models\ContactEmail;
use App\Models\ContactPhone;
use App\Models\Relationship;
use App\Models\User;

class NetworkMapService
{
    public function __construct(private readonly RelationshipService $relationshipService)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function ownerMeta(?User $user = null): array
    {
        $ownerName = trim((string) ($user?->name ?? config('ppn.owner.name', 'Owner')));
        $firstName = explode(' ', $ownerName)[0] ?: config('ppn.owner.first_name', 'You');
        $email = (string) ($user?->email ?? config('ppn.owner.email', ''));

        return [
            'id' => 'owner',
            'name' => $ownerName !== '' ? $ownerName : 'Owner',
            'first_name' => $firstName !== '' ? $firstName : 'You',
            'email' => $email,
            'avatar' => asset(config('ppn.owner.avatar', 'assets/images/default-avatar.svg')),
            'settings_url' => null,
        ];
    }

    /**
     * Build the exact JSON payload consumed by public/assets/js/ppn-network.js
     * and resources/views/network/index.blade.php.
     *
     * @return array<string, mixed>
     */
    public function buildPayload(?User $user = null): array
    {
        $defaultAvatar = asset('assets/images/default-avatar.svg');

        $circles = Circle::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(static fn (Circle $circle): array => [
                'id' => $circle->id,
                'name' => $circle->name,
                'color' => $circle->color ?: '#072F1F',
                'cadence_days' => $circle->cadence_days,
            ])
            ->values()
            ->all();

        $contacts = Contact::query()
            ->with(['circles', 'phones', 'emails', 'addresses'])
            ->orderBy('full_name')
            ->get()
            ->map(static function (Contact $contact) use ($defaultAvatar): array {
                $circleNames = $contact->circles->pluck('name')->values()->all();
                $primaryCircle = $circleNames[0] ?? '';

                $role = implode(', ', array_filter([
                    $contact->job_title ? trim($contact->job_title) : null,
                    $contact->company ? trim($contact->company) : null,
                ]));

                /** @var ContactAddress|null $firstAddress */
                $firstAddress = $contact->addresses->first();
                $location = '';
                if ($firstAddress !== null) {
                    $cityCountry = array_filter([
                        $firstAddress->city ? trim($firstAddress->city) : null,
                        $firstAddress->country ? trim($firstAddress->country) : null,
                    ]);
                    $location = $cityCountry !== []
                        ? implode(', ', $cityCountry)
                        : (string) $firstAddress->formatted();
                }

                /** @var ContactPhone|null $primaryPhone */
                $primaryPhone = $contact->phones->firstWhere('is_primary', true) ?? $contact->phones->first();

                /** @var ContactPhone|null $whatsappPhone */
                $whatsappPhone = $contact->phones->first(
                    static fn (ContactPhone $phone): bool => strtolower($phone->type) === 'whatsapp'
                ) ?? $contact->phones->first(
                    static fn (ContactPhone $phone): bool => strtolower($phone->type) === 'mobile'
                ) ?? $primaryPhone;

                $whatsappDigits = $whatsappPhone?->number
                    ? (preg_replace('/\D+/', '', $whatsappPhone->number) ?? '')
                    : '';

                /** @var ContactEmail|null $primaryEmail */
                $primaryEmail = $contact->emails->firstWhere('is_primary', true) ?? $contact->emails->first();

                return [
                    'id' => $contact->id,
                    'name' => $contact->full_name,
                    'nickname' => $contact->nickname ?? '',
                    'role' => $role,
                    'circle' => $primaryCircle,
                    'circles' => $circleNames,
                    'location' => $location,
                    'avatar' => $contact->photoUrl() ?? $defaultAvatar,
                    'phone' => $primaryPhone?->number ?? '',
                    'whatsapp' => $whatsappDigits,
                    'email' => $primaryEmail?->address ?? '',
                    'edit_url' => route('contacts.edit', $contact->id),
                ];
            })
            ->values()
            ->all();

        $allRelationships = Relationship::query()->orderBy('id')->get();

        $relationships = $allRelationships
            ->where('is_owner_link', false)
            ->map(static fn (Relationship $rel): array => $rel->toGraphEdgeArray())
            ->values()
            ->all();

        $ownerLinks = $allRelationships
            ->where('is_owner_link', true)
            ->map(static fn (Relationship $rel): array => $rel->toGraphEdgeArray())
            ->values()
            ->all();

        $relationshipTypes = $this->relationshipService
            ->listTypes()
            ->map(static fn ($type): array => $type->toApiArray())
            ->values()
            ->all();

        return [
            'owner' => $this->ownerMeta($user),
            'circles' => $circles,
            'contacts' => $contacts,
            'relationships' => $relationships,
            'owner_links' => $ownerLinks,
            'relationship_types' => $relationshipTypes,
        ];
    }

    /**
     * Compute the shortest bidirectional relationship path between two nodes ('owner' or contact ID).
     *
     * @return array<string, mixed>
     */
    public function findShortestPath(string $fromId, string $toId, bool $includeOwner = true, ?User $user = null): array
    {
        if ($fromId === $toId) {
            return [
                'found' => true,
                'hops' => 0,
                'nodes' => [$this->describeNode($fromId, $user)],
                'edges' => [],
            ];
        }

        $adjacency = [];
        $edges = Relationship::query()
            ->when(! $includeOwner && $fromId !== 'owner' && $toId !== 'owner', static function ($query): void {
                $query->where('is_owner_link', false);
            })
            ->orderBy('id')
            ->get();

        foreach ($edges as $edge) {
            $fromKey = $edge->is_owner_link ? 'owner' : (string) $edge->from_contact_id;
            $toKey = (string) $edge->to_contact_id;
            $edgeGraphId = $edge->is_owner_link ? 'owner-'.$edge->id : 'rel-'.$edge->id;

            $adjacency[$fromKey][] = [
                'next' => $toKey,
                'edge_id' => $edgeGraphId,
                'relationship_id' => $edge->id,
                'is_owner_link' => (bool) $edge->is_owner_link,
                'category' => $edge->category,
                'label' => $edge->label,
            ];

            $adjacency[$toKey][] = [
                'next' => $fromKey,
                'edge_id' => $edgeGraphId,
                'relationship_id' => $edge->id,
                'is_owner_link' => (bool) $edge->is_owner_link,
                'category' => $edge->category,
                'label' => $edge->reciprocal,
            ];
        }

        $queue = [[$fromId]];
        $visited = [$fromId => true];
        $parentEdge = [];
        $foundPath = null;

        while ($queue !== []) {
            $path = array_shift($queue);
            $current = $path[count($path) - 1];

            if ($current === $toId) {
                $foundPath = $path;
                break;
            }

            foreach ($adjacency[$current] ?? [] as $neighbor) {
                $nextId = $neighbor['next'];
                if (! isset($visited[$nextId])) {
                    $visited[$nextId] = true;
                    $parentEdge[$nextId] = $neighbor;
                    $nextPath = $path;
                    $nextPath[] = $nextId;
                    $queue[] = $nextPath;
                }
            }
        }

        if ($foundPath === null) {
            return [
                'found' => false,
                'hops' => 0,
                'nodes' => [],
                'edges' => [],
            ];
        }

        $contactsById = Contact::query()
            ->with(['circles'])
            ->whereIn('id', array_values(array_filter($foundPath, static fn (string $id): bool => $id !== 'owner')))
            ->get()
            ->keyBy(static fn (Contact $contact): string => (string) $contact->id);

        $nodesOut = [];
        foreach ($foundPath as $nodeId) {
            $nodesOut[] = $this->describeNode($nodeId, $user, $contactsById->get($nodeId));
        }

        $edgesOut = [];
        for ($i = 1, $len = count($foundPath); $i < $len; $i++) {
            $step = $parentEdge[$foundPath[$i]];
            $edgesOut[] = [
                'edge_id' => $step['edge_id'],
                'relationship_id' => $step['relationship_id'],
                'is_owner_link' => $step['is_owner_link'],
                'from' => $foundPath[$i - 1],
                'to' => $foundPath[$i],
                'category' => $step['category'],
                'label' => $step['label'],
            ];
        }

        return [
            'found' => true,
            'hops' => count($edgesOut),
            'nodes' => $nodesOut,
            'edges' => $edgesOut,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function describeNode(string $nodeId, ?User $user = null, ?Contact $contact = null): array
    {
        if ($nodeId === 'owner') {
            $owner = $this->ownerMeta($user);

            return [
                'id' => 'owner',
                'is_owner' => true,
                'name' => $owner['name'],
                'avatar' => $owner['avatar'],
                'circle' => 'Owner',
            ];
        }

        $resolved = $contact ?? Contact::query()->with(['circles'])->find((int) $nodeId);

        return [
            'id' => $resolved ? $resolved->id : (int) $nodeId,
            'is_owner' => false,
            'name' => $resolved?->full_name ?? 'Unknown Contact',
            'avatar' => $resolved?->photoUrl() ?? asset('assets/images/default-avatar.svg'),
            'circle' => $resolved?->circles->first()?->name ?? '',
        ];
    }
}
