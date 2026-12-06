<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Interaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InteractionService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function queryList(array $filters): LengthAwarePaginator
    {
        $query = Interaction::query()->with(['contact']);

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($outer) use ($like): void {
                $outer->where('summary', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhere('followup_note', 'like', $like)
                    ->orWhere('type', 'like', $like)
                    ->orWhereHas('contact', static function ($q) use ($like): void {
                        $q->where('full_name', 'like', $like)
                            ->orWhere('nickname', 'like', $like)
                            ->orWhere('company', 'like', $like);
                    });
            });
        }

        if (! empty($filters['contact_id']) && is_numeric($filters['contact_id'])) {
            $contactId = (int) $filters['contact_id'];
            if ($contactId > 0) {
                $query->where('contact_id', $contactId);
            }
        }

        $type = trim((string) ($filters['type'] ?? ''));
        if ($type !== '') {
            $query->where('type', $type);
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '') {
            try {
                $start = Carbon::parse($dateFrom)->startOfDay();
                $query->where('occurred_at', '>=', $start);
            } catch (\Throwable) {
                // Ignore invalid date filter strings
            }
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '') {
            try {
                $end = Carbon::parse($dateTo)->endOfDay();
                $query->where('occurred_at', '<=', $end);
            } catch (\Throwable) {
                // Ignore invalid date filter strings
            }
        }

        if (array_key_exists('has_followup', $filters) && $filters['has_followup'] !== '' && $filters['has_followup'] !== null) {
            $hasFollowup = filter_var($filters['has_followup'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($hasFollowup === true) {
                $query->where(static function ($q): void {
                    $q->whereNotNull('followup_date')
                        ->orWhereNotNull('followup_note');
                });
            } elseif ($hasFollowup === false) {
                $query->whereNull('followup_date')
                    ->whereNull('followup_note');
            }
        }

        $sort = (string) ($filters['sort'] ?? 'latest');
        if ($sort === 'oldest') {
            $query->orderBy('occurred_at')->orderBy('id');
        } else {
            $query->orderByDesc('occurred_at')->orderByDesc('id');
        }

        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Interaction
    {
        return DB::transaction(function () use ($data): Interaction {
            $interaction = Interaction::query()->create([
                'contact_id' => (int) $data['contact_id'],
                'type' => $data['type'],
                'occurred_at' => Carbon::parse((string) $data['occurred_at']),
                'summary' => $data['summary'] ?? null,
                'notes' => $data['notes'],
                'followup_date' => $data['followup_date'] ?? null,
                'followup_note' => $data['followup_note'] ?? null,
            ]);

            $this->syncContactLastContactedAt($interaction->contact);

            return $interaction->fresh(['contact']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Interaction $interaction, array $data): Interaction
    {
        return DB::transaction(function () use ($interaction, $data): Interaction {
            $previousContactId = $interaction->contact_id;

            $updates = [];
            foreach (['contact_id', 'type', 'summary', 'notes', 'followup_date', 'followup_note'] as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = $field === 'contact_id' ? (int) $data[$field] : $data[$field];
                }
            }

            if (array_key_exists('occurred_at', $data)) {
                $updates['occurred_at'] = Carbon::parse((string) $data['occurred_at']);
            }

            if ($updates !== []) {
                $interaction->forceFill($updates)->save();
            }

            $interaction->refresh()->load('contact');
            $this->syncContactLastContactedAt($interaction->contact);

            if ($previousContactId !== $interaction->contact_id) {
                $this->syncContactLastContactedAt(Contact::query()->find($previousContactId));
            }

            return $interaction;
        });
    }

    public function delete(Interaction $interaction): void
    {
        DB::transaction(function () use ($interaction): void {
            $contact = $interaction->contact;
            $interaction->delete();
            $this->syncContactLastContactedAt($contact);
        });
    }

    private function syncContactLastContactedAt(?Contact $contact): void
    {
        if ($contact === null) {
            return;
        }

        $latest = Interaction::query()
            ->where('contact_id', $contact->id)
            ->max('occurred_at');

        $contact->forceFill([
            'last_contacted_at' => $latest ? Carbon::parse((string) $latest) : null,
        ])->save();
    }
}
