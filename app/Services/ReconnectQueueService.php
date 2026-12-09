<?php

namespace App\Services;

use App\Models\Circle;
use App\Models\Contact;
use App\Models\ContactAddress;
use App\Models\Interaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReconnectQueueService
{
    private const CHECKIN_METHOD_TO_TYPE = [
        'Phone Call' => 'Call',
        'Call' => 'Call',
        'WhatsApp' => 'WhatsApp / Message',
        'WhatsApp / Message' => 'WhatsApp / Message',
        'In-Person' => 'Meeting',
        'Meeting' => 'Meeting',
        'Email' => 'Email',
    ];

    public function __construct(private readonly InteractionService $interactionService)
    {
    }

    /**
     * List Keep-in-Touch reconnect queue items with summary KPI counts, filters, and pagination.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listQueue(array $filters = []): array
    {
        $today = Carbon::today()->startOfDay();

        $contacts = Contact::query()
            ->with(['circles', 'phones', 'emails', 'addresses'])
            ->get();

        $allItems = [];
        $summary = [
            'total_due' => 0,
            'overdue' => 0,
            'due_today' => 0,
            'due_this_week' => 0,
            'upcoming_7d' => 0,
            'snoozed' => 0,
            'on_track' => 0,
            'paused' => 0,
            'recent_checkins' => 0,
            'badge_count' => 0,
            'badge_variant' => 'none',
        ];

        foreach ($contacts as $contact) {
            $item = $this->formatQueueItem($contact, $today);
            $allItems[] = $item;

            if ($item['status'] === 'paused') {
                $summary['paused']++;
            } elseif ($item['status'] === 'overdue') {
                $summary['overdue']++;
                $summary['total_due']++;
            } elseif ($item['status'] === 'due_today') {
                $summary['due_today']++;
                $summary['due_this_week']++;
                $summary['total_due']++;
            } elseif ($item['status'] === 'due_soon') {
                $summary['due_this_week']++;
                $summary['total_due']++;
            } elseif ($item['status'] === 'on_track') {
                $summary['on_track']++;
            }

            if ($item['cadence_enabled'] && $item['days_delta'] !== null && $item['days_delta'] >= 0 && $item['days_delta'] <= 7) {
                $summary['upcoming_7d']++;
            }

            if ($item['is_snoozed'] && $item['cadence_enabled']) {
                $summary['snoozed']++;
            }
        }

        $summary['badge_count'] = $summary['overdue'] > 0 ? $summary['overdue'] : $summary['upcoming_7d'];
        $summary['badge_variant'] = $summary['overdue'] > 0 ? 'overdue' : ($summary['upcoming_7d'] > 0 ? 'upcoming' : 'none');

        $statusFilter = trim((string) ($filters['status'] ?? 'due'));
        $circleId = ! empty($filters['circle_id']) && is_numeric($filters['circle_id'])
            ? (int) $filters['circle_id']
            : null;
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $sort = trim((string) ($filters['sort'] ?? 'urgency'));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 12)));
        $requestedPage = (int) ($filters['page'] ?? 1);

        $allCheckins = $this->collectCheckinEntries();
        $summary['recent_checkins'] = count($allCheckins);

        if ($statusFilter === 'recent_checkins') {
            $filteredCheckins = array_values(array_filter(
                $allCheckins,
                static function (array $entry) use ($circleId, $search): bool {
                    if ($circleId !== null) {
                        $hasCircle = false;
                        foreach ($entry['circles'] as $circle) {
                            if ((int) $circle['id'] === $circleId) {
                                $hasCircle = true;
                                break;
                            }
                        }
                        if (! $hasCircle) {
                            return false;
                        }
                    }

                    if ($search !== '') {
                        $circleNames = array_map(static fn (array $c): string => (string) $c['name'], $entry['circles']);
                        $haystack = mb_strtolower(implode(' ', array_filter([
                            $entry['contact_name'],
                            $entry['contact_nickname'] ?? '',
                            $entry['contact_company'] ?? '',
                            $entry['type'],
                            $entry['notes'] ?? '',
                            implode(' ', $circleNames),
                        ])));
                        if (! str_contains($haystack, $search)) {
                            return false;
                        }
                    }

                    return true;
                }
            ));

            if ($sort === 'name_asc') {
                usort($filteredCheckins, static function (array $a, array $b): int {
                    $cmp = strcasecmp((string) $a['contact_name'], (string) $b['contact_name']);
                    if ($cmp !== 0) {
                        return $cmp;
                    }

                    return $b['id'] <=> $a['id'];
                });
            }

            $total = count($filteredCheckins);
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = max(1, min($lastPage, $requestedPage));
            $offset = ($page - 1) * $perPage;
            $pagedCheckins = array_slice($filteredCheckins, $offset, $perPage);

            return [
                'items' => $pagedCheckins,
                'summary' => $summary,
                'recent_checkins' => array_slice($allCheckins, 0, 8),
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => $lastPage,
                    'from' => $total > 0 ? $offset + 1 : null,
                    'to' => $total > 0 ? $offset + count($pagedCheckins) : null,
                ],
            ];
        }

        $filtered = array_values(array_filter(
            $allItems,
            static function (array $item) use ($statusFilter, $circleId, $search): bool {
                $matchesStatus = match ($statusFilter) {
                    'overdue' => $item['status'] === 'overdue',
                    'upcoming' => $item['cadence_enabled'] && $item['days_delta'] !== null && $item['days_delta'] >= 0 && $item['days_delta'] <= 7,
                    'due_this_week' => in_array($item['status'], ['due_today', 'due_soon'], true),
                    'snoozed' => $item['is_snoozed'] && $item['cadence_enabled'],
                    'all_active' => $item['cadence_enabled'] && $item['next_checkin_date'] !== null,
                    'paused' => $item['status'] === 'paused',
                    default => in_array($item['status'], ['overdue', 'due_today', 'due_soon'], true),
                };

                if (! $matchesStatus) {
                    return false;
                }

                if ($circleId !== null) {
                    $hasCircle = false;
                    foreach ($item['circles'] as $circle) {
                        if ((int) $circle['id'] === $circleId) {
                            $hasCircle = true;
                            break;
                        }
                    }
                    if (! $hasCircle) {
                        return false;
                    }
                }

                if ($search !== '') {
                    $circleNames = array_map(static fn (array $c): string => (string) $c['name'], $item['circles']);
                    $haystack = mb_strtolower(implode(' ', array_filter([
                        $item['full_name'],
                        $item['nickname'] ?? '',
                        $item['company'] ?? '',
                        $item['job_title'] ?? '',
                        $item['location'] ?? '',
                        $item['snooze_reason'] ?? '',
                        implode(' ', $circleNames),
                    ])));
                    if (! str_contains($haystack, $search)) {
                        return false;
                    }
                }

                return true;
            }
        ));

        usort($filtered, static function (array $a, array $b) use ($sort): int {
            if ($sort === 'name_asc') {
                return strcasecmp($a['full_name'], $b['full_name']);
            }

            if ($sort === 'last_contacted') {
                $aTs = $a['last_contacted_at'] ?? '';
                $bTs = $b['last_contacted_at'] ?? '';
                if ($aTs === '' && $bTs !== '') {
                    return -1;
                }
                if ($aTs !== '' && $bTs === '') {
                    return 1;
                }
                $cmp = strcmp($aTs, $bTs);
                if ($cmp !== 0) {
                    return $cmp;
                }

                return strcasecmp($a['full_name'], $b['full_name']);
            }

            // Default: urgency (days_delta ASC, nulls last)
            $aDelta = $a['days_delta'];
            $bDelta = $b['days_delta'];
            if ($aDelta === null && $bDelta !== null) {
                return 1;
            }
            if ($aDelta !== null && $bDelta === null) {
                return -1;
            }
            if ($aDelta !== null && $bDelta !== null && $aDelta !== $bDelta) {
                return $aDelta <=> $bDelta;
            }

            return strcasecmp($a['full_name'], $b['full_name']);
        });

        $total = count($filtered);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($lastPage, $requestedPage));
        $offset = ($page - 1) * $perPage;
        $pagedItems = array_slice($filtered, $offset, $perPage);

        return [
            'items' => $pagedItems,
            'summary' => $summary,
            'recent_checkins' => array_slice($allCheckins, 0, 8),
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
                'from' => $total > 0 ? $offset + 1 : null,
                'to' => $total > 0 ? $offset + count($pagedItems) : null,
            ],
        ];
    }

    /**
     * List all cadence-enabled contacts that are overdue or due within the next $upcomingDays days.
     *
     * @return list<array<string, mixed>>
     */
    public function listDueAndUpcoming(int $upcomingDays = 7, ?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();

        $contacts = Contact::query()
            ->with(['circles', 'phones', 'emails', 'addresses'])
            ->where('cadence_enabled', true)
            ->get();

        $items = [];
        foreach ($contacts as $contact) {
            $item = $this->formatQueueItem($contact, $today);
            if ($item['days_delta'] !== null && $item['days_delta'] <= $upcomingDays) {
                $items[] = $item;
            }
        }

        return array_values($items);
    }

    /**
     * Format a single contact as a reconnect queue entry.
     *
     * @return array<string, mixed>
     */
    public function formatQueueItem(Contact $contact, ?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $dueDate = $contact->effectiveNextCheckinDate();
        $cadenceDays = $contact->effectiveCadenceDays();

        $snoozedUntil = $contact->snoozed_until?->copy()->startOfDay();
        $isSnoozed = (bool) $contact->cadence_enabled
            && $snoozedUntil !== null
            && $snoozedUntil->gte($today);

        $daysDelta = null;
        if (! $contact->cadence_enabled) {
            $status = 'paused';
            $statusLabel = 'Cadence paused';
            $statusBadgeClass = '';
        } elseif ($dueDate === null) {
            $status = 'unscheduled';
            $statusLabel = 'No cadence set';
            $statusBadgeClass = '';
        } else {
            $daysDelta = $this->diffCalendarDays($today, $dueDate);
            if ($daysDelta < 0) {
                $status = 'overdue';
                $statusLabel = abs($daysDelta).'d overdue';
                $statusBadgeClass = 'failed';
            } elseif ($daysDelta === 0) {
                $status = 'due_today';
                $statusLabel = 'Due today';
                $statusBadgeClass = 'pending';
            } elseif ($daysDelta <= $contact->dueSoonWindowDays()) {
                $status = 'due_soon';
                $statusLabel = "Due in {$daysDelta}d";
                $statusBadgeClass = 'pending';
            } else {
                $status = 'on_track';
                $statusLabel = "In {$daysDelta}d";
                $statusBadgeClass = 'success';
            }
        }

        /** @var ContactAddress|null $firstAddress */
        $firstAddress = $contact->addresses->first();
        $location = null;
        if ($firstAddress !== null) {
            $cityCountry = array_filter([$firstAddress->city, $firstAddress->country]);
            $location = $cityCountry !== [] ? implode(', ', $cityCountry) : ($firstAddress->formatted() ?: null);
        }

        return [
            'contact_id' => $contact->id,
            'full_name' => $contact->full_name,
            'nickname' => $contact->nickname,
            'photo_url' => $contact->photoUrl(),
            'company' => $contact->company,
            'job_title' => $contact->job_title,
            'location' => $location,
            'circles' => $contact->circles->map(static fn (Circle $circle): array => [
                'id' => $circle->id,
                'name' => $circle->name,
                'color' => $circle->color,
                'cadence_days' => $circle->cadence_days,
            ])->values()->all(),
            'cadence_enabled' => (bool) $contact->cadence_enabled,
            'cadence_mode' => $contact->cadence_mode,
            'cadence_days' => $cadenceDays,
            'last_contacted_at' => $contact->last_contacted_at?->toIso8601String(),
            'last_contacted_label' => $this->formatLastContactedLabel($contact->last_contacted_at, $today),
            'next_checkin_date' => $dueDate?->toDateString(),
            'next_checkin_label' => $dueDate?->format('M j, Y'),
            'next_checkin_time' => $contact->next_checkin_time,
            'effective_checkin_time' => $contact->effectiveCheckinTime(),
            'snoozed_until' => $contact->snoozed_until?->format('Y-m-d'),
            'snooze_reason' => $contact->snooze_reason,
            'is_snoozed' => $isSnoozed,
            'days_delta' => $daysDelta,
            'status' => $status,
            'status_label' => $statusLabel,
            'status_badge_class' => $statusBadgeClass,
            'quick_actions' => $contact->quickActions(),
            'edit_url' => route('contacts.edit', $contact->id, false),
        ];
    }

    /**
     * Log a keep-in-touch check-in interaction, clear snooze, and advance the contact's next check-in date.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function logCheckin(Contact $contact, array $data): array
    {
        return DB::transaction(function () use ($contact, $data): array {
            $method = trim((string) ($data['method'] ?? 'Phone Call'));
            $interactionType = self::CHECKIN_METHOD_TO_TYPE[$method] ?? 'Call';

            $rawDate = trim((string) ($data['checked_in_at'] ?? ''));
            if ($rawDate === '') {
                $checkedInAt = now();
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) === 1 && $rawDate === Carbon::today()->toDateString()) {
                $checkedInAt = now();
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) === 1) {
                $checkedInAt = Carbon::createFromFormat('Y-m-d', $rawDate)->setTime(12, 0);
            } else {
                $checkedInAt = Carbon::parse($rawDate);
            }

            $note = trim((string) ($data['note'] ?? ''));
            $interaction = $this->interactionService->create([
                'contact_id' => $contact->id,
                'type' => $interactionType,
                'occurred_at' => $checkedInAt->toDateTimeString(),
                'summary' => 'Keep-in-Touch Check-In',
                'notes' => $note !== '' ? $note : "Logged {$method} check-in.",
            ]);

            $contact->refresh()->load(['circles', 'phones', 'emails', 'addresses']);
            $effectiveDays = $contact->effectiveCadenceDays();
            $anchorDate = ($contact->last_contacted_at !== null && $contact->last_contacted_at->gt($checkedInAt))
                ? $contact->last_contacted_at
                : $checkedInAt;
            $nextDate = ($contact->cadence_enabled && $effectiveDays !== null && $effectiveDays > 0)
                ? $anchorDate->copy()->startOfDay()->addDays($effectiveDays)->toDateString()
                : null;

            $contact->forceFill([
                'next_checkin_date' => $nextDate,
                'snoozed_until' => null,
                'snooze_reason' => null,
            ])->save();

            return [
                'item' => $this->formatQueueItem($contact->fresh(['circles', 'phones', 'emails', 'addresses'])),
                'interaction' => $interaction->toApiArray(),
            ];
        });
    }

    /**
     * Snooze a contact's keep-in-touch check-in reminder.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function snooze(Contact $contact, array $data): array
    {
        $today = Carbon::today()->startOfDay();
        $duration = (string) ($data['snooze_duration'] ?? '1_week');

        $targetDate = match ($duration) {
            '3_days' => $today->copy()->addDays(3),
            '1_week' => $today->copy()->addDays(7),
            '2_weeks' => $today->copy()->addDays(14),
            '1_month' => $today->copy()->addMonthNoOverflow(),
            'custom' => Carbon::createFromFormat('Y-m-d', (string) $data['snooze_until'])->startOfDay(),
            default => $today->copy()->addDays(7),
        };

        $reason = trim((string) ($data['snooze_reason'] ?? ''));

        $contact->forceFill([
            'cadence_enabled' => true,
            'next_checkin_date' => $targetDate->toDateString(),
            'snoozed_until' => $targetDate->toDateString(),
            'snooze_reason' => $reason !== '' ? $reason : null,
        ])->save();

        return [
            'item' => $this->formatQueueItem($contact->fresh(['circles', 'phones', 'emails', 'addresses']), $today),
        ];
    }

    /**
     * Pause, resume, or update a contact's check-in cadence settings.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateCadence(Contact $contact, array $data): array
    {
        $updates = [];

        if (array_key_exists('cadence_enabled', $data)) {
            $updates['cadence_enabled'] = (bool) $data['cadence_enabled'];
        }

        if (array_key_exists('cadence_mode', $data) || array_key_exists('cadence_days', $data)) {
            $cadenceDays = array_key_exists('cadence_days', $data)
                ? ($data['cadence_days'] !== null && $data['cadence_days'] !== '' ? (int) $data['cadence_days'] : null)
                : $contact->cadence_days;

            $cadenceMode = $data['cadence_mode']
                ?? ($cadenceDays !== null ? 'custom' : 'circle_default');

            if ($cadenceMode === 'circle_default') {
                $cadenceDays = null;
            }

            $updates['cadence_mode'] = $cadenceMode;
            $updates['cadence_days'] = $cadenceDays;
        }

        if (array_key_exists('next_checkin_date', $data)) {
            $updates['next_checkin_date'] = $data['next_checkin_date'];
        }

        if (array_key_exists('next_checkin_time', $data)) {
            $updates['next_checkin_time'] = $data['next_checkin_time'];
        }

        if ($updates !== []) {
            $contact->forceFill($updates)->save();
        }

        $contact->refresh()->load(['circles', 'phones', 'emails', 'addresses']);

        if (! $contact->cadence_enabled) {
            $contact->forceFill([
                'snoozed_until' => null,
                'snooze_reason' => null,
            ])->save();
        } elseif (! array_key_exists('next_checkin_date', $data) && $contact->next_checkin_date === null) {
            $effectiveDays = $contact->effectiveCadenceDays();
            if ($effectiveDays !== null && $effectiveDays > 0) {
                $contact->forceFill([
                    'next_checkin_date' => Carbon::today()->addDays($effectiveDays)->toDateString(),
                ])->save();
            }
        }

        return [
            'item' => $this->formatQueueItem($contact->fresh(['circles', 'phones', 'emails', 'addresses'])),
        ];
    }

    /**
     * Fetch Keep-in-Touch check-in interactions ordered newest-first.
     *
     * @return list<array<string, mixed>>
     */
    private function collectCheckinEntries(): array
    {
        return Interaction::query()
            ->with(['contact.circles'])
            ->where('summary', 'Keep-in-Touch Check-In')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get()
            ->filter(static fn (Interaction $interaction): bool => $interaction->contact !== null)
            ->map(static function (Interaction $interaction): array {
                $contact = $interaction->contact;
                $nextCheckin = $contact?->effectiveNextCheckinDate();

                return [
                    'entry_kind' => 'checkin',
                    'id' => $interaction->id,
                    'contact_id' => $interaction->contact_id,
                    'contact_name' => $contact?->full_name ?? 'Unknown Contact',
                    'contact_nickname' => $contact?->nickname,
                    'contact_company' => $contact?->company,
                    'contact_photo_url' => $contact?->photoUrl(),
                    'circles' => $contact
                        ? $contact->circles->map(static fn (Circle $circle): array => [
                            'id' => $circle->id,
                            'name' => $circle->name,
                            'color' => $circle->color,
                        ])->values()->all()
                        : [],
                    'type' => $interaction->type,
                    'occurred_at' => $interaction->occurred_at?->toIso8601String(),
                    'occurred_at_label' => $interaction->occurred_at?->format('M j, Y · g:i A') ?? '',
                    'notes' => $interaction->notes,
                    'next_checkin_date' => $nextCheckin?->toDateString(),
                    'next_checkin_label' => $nextCheckin?->format('M j, Y'),
                    'edit_url' => route('contacts.edit', $interaction->contact_id, false),
                ];
            })
            ->values()
            ->all();
    }

    private function formatLastContactedLabel(?Carbon $lastContactedAt, Carbon $today): string
    {
        if ($lastContactedAt === null) {
            return 'Never';
        }

        $days = $this->diffCalendarDays($lastContactedAt->copy()->startOfDay(), $today);
        if ($days <= 0) {
            return 'Today';
        }
        if ($days === 1) {
            return 'Yesterday';
        }

        return "{$days}d ago";
    }

    private function diffCalendarDays(Carbon $from, Carbon $to): int
    {
        return (int) round($from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay(), false));
    }
}
