<?php

namespace App\Services;

use App\Models\Circle;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Reminder;
use App\Models\ReminderEmailLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReminderService
{
    /**
     * Query unified reminders (custom reminders, contact birthdays/anniversaries, and interaction follow-ups).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listUnified(array $filters = []): array
    {
        $today = Carbon::today()->startOfDay();
        $allItems = $this->collectAllUnifiedItems($today);

        $summary = [
            'overdue' => 0,
            'today' => 0,
            'this_week' => 0,
            'upcoming_30d' => 0,
            'completed' => 0,
            'total_active' => 0,
            'badge_count' => 0,
            'badge_variant' => 'none',
        ];

        foreach ($allItems as $item) {
            if ($item['status'] !== Reminder::STATUS_PENDING) {
                $summary['completed']++;

                continue;
            }

            $summary['total_active']++;
            $days = $item['days_delta'];

            if ($days < 0) {
                $summary['overdue']++;
            }
            if ($days === 0) {
                $summary['today']++;
            }
            if ($days >= 0 && $days <= 7) {
                $summary['this_week']++;
            }
            if ($days >= 0 && $days <= 30) {
                $summary['upcoming_30d']++;
            }
        }

        $summary['badge_count'] = $summary['overdue'] > 0 ? $summary['overdue'] : $summary['this_week'];
        $summary['badge_variant'] = $summary['overdue'] > 0 ? 'overdue' : ($summary['this_week'] > 0 ? 'upcoming' : 'none');

        $view = trim((string) ($filters['view'] ?? 'upcoming'));
        $type = trim((string) ($filters['type'] ?? ''));
        $source = trim((string) ($filters['source'] ?? ''));
        $contactId = ! empty($filters['contact_id']) && is_numeric($filters['contact_id'])
            ? (int) $filters['contact_id']
            : null;
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));

        $filtered = array_values(array_filter(
            $allItems,
            static function (array $item) use ($view, $type, $source, $contactId, $search): bool {
                $isPending = $item['status'] === Reminder::STATUS_PENDING;

                $matchesView = match ($view) {
                    'overdue' => $isPending && $item['days_delta'] < 0,
                    'week' => $isPending && $item['days_delta'] >= 0 && $item['days_delta'] <= 7,
                    'completed' => ! $isPending,
                    'all' => true,
                    default => $isPending && ($item['days_delta'] <= 90 || $item['source'] === 'reminder'),
                };
                if (! $matchesView) {
                    return false;
                }

                if ($type !== '' && $item['type'] !== $type) {
                    return false;
                }

                if ($source !== '') {
                    if ($source === 'contact_dates') {
                        if (! in_array($item['source'], ['birthday', 'anniversary'], true)) {
                            return false;
                        }
                    } elseif ($item['source'] !== $source) {
                        return false;
                    }
                }

                if ($contactId !== null && $item['contact_id'] !== $contactId) {
                    return false;
                }

                if ($search !== '') {
                    $contact = $item['contact'] ?? [];
                    $circleNames = array_map(
                        static fn (array $c): string => (string) ($c['name'] ?? ''),
                        $contact['circles'] ?? []
                    );
                    $haystack = mb_strtolower(implode(' ', array_filter([
                        $item['title'] ?? '',
                        $item['notes'] ?? '',
                        $item['type'] ?? '',
                        $contact['full_name'] ?? '',
                        $contact['nickname'] ?? '',
                        $contact['company'] ?? '',
                        implode(' ', $circleNames),
                    ])));
                    if (! str_contains($haystack, $search)) {
                        return false;
                    }
                }

                return true;
            }
        ));

        usort($filtered, static function (array $a, array $b) use ($view): int {
            if ($view === 'completed') {
                $dateCompare = strcmp((string) ($b['completed_at'] ?? $b['remind_date']), (string) ($a['completed_at'] ?? $a['remind_date']));
                if ($dateCompare !== 0) {
                    return $dateCompare;
                }

                return strcasecmp((string) $a['title'], (string) $b['title']);
            }

            $aPending = $a['status'] === Reminder::STATUS_PENDING ? 0 : 1;
            $bPending = $b['status'] === Reminder::STATUS_PENDING ? 0 : 1;
            if ($aPending !== $bPending) {
                return $aPending <=> $bPending;
            }

            if ($a['days_delta'] !== $b['days_delta']) {
                return $a['days_delta'] <=> $b['days_delta'];
            }

            return strcasecmp((string) $a['title'], (string) $b['title']);
        });

        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 12)));
        $total = count($filtered);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($lastPage, (int) ($filters['page'] ?? 1)));
        $offset = ($page - 1) * $perPage;
        $pagedItems = array_slice($filtered, $offset, $perPage);

        return [
            'items' => $pagedItems,
            'summary' => $summary,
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
     * List all pending unified reminders that are overdue or due within the next $upcomingDays days.
     *
     * @return list<array<string, mixed>>
     */
    public function listDueAndUpcoming(int $upcomingDays = 7, ?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $allItems = $this->collectAllUnifiedItems($today);

        return array_values(array_filter(
            $allItems,
            static fn (array $item): bool => $item['status'] === Reminder::STATUS_PENDING
                && $item['days_delta'] <= $upcomingDays
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Reminder
    {
        return DB::transaction(function () use ($data): Reminder {
            $status = $data['status'] ?? Reminder::STATUS_PENDING;

            $reminder = Reminder::query()->create([
                'contact_id' => (int) $data['contact_id'],
                'type' => $data['type'],
                'title' => trim((string) $data['title']),
                'remind_date' => $data['remind_date'],
                'remind_time' => $data['remind_time'] ?? null,
                'recurrence' => $data['recurrence'] ?? 'none',
                'lead_times' => array_key_exists('lead_times', $data)
                    ? array_values((array) ($data['lead_times'] ?? []))
                    : ['7_days', '1_day', 'day_of', '1_hour', '15_mins'],
                'channels' => array_key_exists('channels', $data)
                    ? array_values((array) ($data['channels'] ?? []))
                    : ['in_app', 'ical'],
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'status' => $status,
                'completed_at' => $status !== Reminder::STATUS_PENDING ? now() : null,
            ]);

            return $reminder->fresh(['contact.circles', 'contact.addresses']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Reminder $reminder, array $data): Reminder
    {
        return DB::transaction(function () use ($reminder, $data): Reminder {
            $updates = [];

            foreach (['contact_id', 'type', 'title', 'remind_date', 'remind_time', 'recurrence', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    if ($field === 'contact_id') {
                        $updates[$field] = (int) $data[$field];
                    } elseif ($field === 'title') {
                        $updates[$field] = trim((string) $data[$field]);
                    } elseif ($field === 'notes') {
                        $trimmed = trim((string) ($data[$field] ?? ''));
                        $updates[$field] = $trimmed === '' ? null : $trimmed;
                    } else {
                        $updates[$field] = $data[$field];
                    }
                }
            }

            if (array_key_exists('lead_times', $data)) {
                $updates['lead_times'] = array_values((array) ($data['lead_times'] ?? []));
            }

            if (array_key_exists('channels', $data)) {
                $updates['channels'] = array_values((array) ($data['channels'] ?? []));
            }

            if (array_key_exists('status', $data)) {
                $updates['status'] = $data['status'];
                $updates['completed_at'] = $data['status'] === Reminder::STATUS_PENDING ? null : ($reminder->completed_at ?? now());
            }

            if ($updates !== []) {
                $reminder->forceFill($updates)->save();
            }

            return $reminder->fresh(['contact.circles', 'contact.addresses']);
        });
    }

    /**
     * Mark a reminder complete or advance a recurring reminder to its next cycle.
     *
     * @return array{reminder: Reminder, advanced: bool, next_date: ?string}
     */
    public function complete(Reminder $reminder): array
    {
        $today = Carbon::today()->startOfDay();
        $recurrence = $reminder->recurrence ?: 'none';

        if ($recurrence !== 'none' && $reminder->remind_date !== null) {
            $nextDate = $this->advanceDate($reminder->remind_date->copy()->startOfDay(), $recurrence);
            while ($nextDate->lt($today)) {
                $nextDate = $this->advanceDate($nextDate, $recurrence);
            }

            $reminder->forceFill([
                'remind_date' => $nextDate->toDateString(),
                'status' => Reminder::STATUS_PENDING,
                'completed_at' => now(),
            ])->save();

            return [
                'reminder' => $reminder->fresh(['contact.circles', 'contact.addresses']),
                'advanced' => true,
                'next_date' => $nextDate->toDateString(),
            ];
        }

        $reminder->forceFill([
            'status' => Reminder::STATUS_COMPLETED,
            'completed_at' => now(),
        ])->save();

        return [
            'reminder' => $reminder->fresh(['contact.circles', 'contact.addresses']),
            'advanced' => false,
            'next_date' => null,
        ];
    }

    public function reopen(Reminder $reminder): Reminder
    {
        $reminder->forceFill([
            'status' => Reminder::STATUS_PENDING,
            'completed_at' => null,
        ])->save();

        return $reminder->fresh(['contact.circles', 'contact.addresses']);
    }

    public function dismiss(Reminder $reminder): Reminder
    {
        $reminder->forceFill([
            'status' => Reminder::STATUS_DISMISSED,
            'completed_at' => now(),
        ])->save();

        return $reminder->fresh(['contact.circles', 'contact.addresses']);
    }

    public function delete(Reminder $reminder): void
    {
        $reminder->delete();
    }

    /**
     * Generate an RFC 5545 iCalendar (.ics) feed for pending reminders, birthdays, anniversaries, and follow-ups.
     */
    public function buildIcsFeed(): string
    {
        $today = Carbon::today()->startOfDay();
        $items = $this->collectAllUnifiedItems($today);
        $dtStamp = now('UTC')->format('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Private Personal Network//Reminders Feed//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:PPN Reminders & Milestones',
        ];

        foreach ($items as $item) {
            if ($item['status'] !== Reminder::STATUS_PENDING) {
                continue;
            }

            if (
                $item['source'] === 'reminder'
                && is_array($item['channels'])
                && $item['channels'] !== []
                && ! in_array('ical', $item['channels'], true)
            ) {
                continue;
            }

            $dateStr = str_replace('-', '', (string) $item['remind_date']);
            $contactName = (string) ($item['contact']['full_name'] ?? 'Contact');
            $summary = $this->escapeIcsText("{$contactName} — {$item['title']}");
            $descParts = array_filter([
                'Type: '.$item['type'],
                $item['notes'] ? 'Notes: '.$item['notes'] : null,
            ]);
            $description = $this->escapeIcsText(implode("\n", $descParts));

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:ppn-'.$item['id'].'@privatenetwork.local';
            $lines[] = 'DTSTAMP:'.$dtStamp;
            $lines[] = 'DTSTART;VALUE=DATE:'.$dateStr;
            $lines[] = 'SUMMARY:'.$summary;
            if ($description !== '') {
                $lines[] = 'DESCRIPTION:'.$description;
            }
            if ($item['recurrence'] === 'yearly') {
                $lines[] = 'RRULE:FREQ=YEARLY';
            } elseif ($item['recurrence'] === 'monthly') {
                $lines[] = 'RRULE:FREQ=MONTHLY';
            } elseif ($item['recurrence'] === 'quarterly') {
                $lines[] = 'RRULE:FREQ=MONTHLY;INTERVAL=3';
            }
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines)."\r\n";
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectAllUnifiedItems(Carbon $today): array
    {
        $items = [];

        $reminders = Reminder::query()
            ->with(['contact.circles', 'contact.addresses', 'emailLogs'])
            ->get();

        foreach ($reminders as $reminder) {
            if ($reminder->contact === null || $reminder->remind_date === null) {
                continue;
            }

            $daysDelta = $this->diffCalendarDays($today, $reminder->remind_date);
            [$dueLabel, $dueBadgeClass] = $this->formatDueMeta($reminder->status, $daysDelta);
            $occurrenceDate = $reminder->remind_date->toDateString();

            $sentLogs = $reminder->emailLogs
                ->where('status', ReminderEmailLog::STATUS_SENT);

            $sentLeadTimes = $sentLogs
                ->filter(static fn (ReminderEmailLog $log): bool => $log->occurrence_date?->toDateString() === $occurrenceDate
                    && in_array($log->lead_time, Reminder::LEAD_TIMES, true))
                ->pluck('lead_time')
                ->unique()
                ->values()
                ->all();

            $lastSentAt = $sentLogs
                ->sortByDesc('sent_at')
                ->first()?->sent_at?->toIso8601String();

            $items[] = [
                'id' => 'reminder-'.$reminder->id,
                'source' => 'reminder',
                'source_label' => 'Custom Reminder',
                'reminder_id' => $reminder->id,
                'interaction_id' => null,
                'contact_id' => $reminder->contact_id,
                'contact' => $this->formatContactSummary($reminder->contact),
                'type' => $reminder->type,
                'title' => $reminder->title,
                'remind_date' => $occurrenceDate,
                'remind_date_label' => $reminder->remind_date->format('M j, Y'),
                'remind_time' => $reminder->remind_time,
                'recurrence' => $reminder->recurrence ?: 'none',
                'lead_times' => is_array($reminder->lead_times) ? array_values($reminder->lead_times) : [],
                'channels' => is_array($reminder->channels) ? array_values($reminder->channels) : [],
                'notes' => $reminder->notes,
                'status' => $reminder->status ?: Reminder::STATUS_PENDING,
                'completed_at' => $reminder->completed_at?->toIso8601String(),
                'days_delta' => $daysDelta,
                'due_label' => $dueLabel,
                'due_badge_class' => $dueBadgeClass,
                'icon' => $this->iconForType($reminder->type),
                'can_edit' => true,
                'can_complete' => ($reminder->status ?: Reminder::STATUS_PENDING) === Reminder::STATUS_PENDING,
                'can_reopen' => ($reminder->status ?: Reminder::STATUS_PENDING) !== Reminder::STATUS_PENDING,
                'can_delete' => true,
                'action_url' => null,
                'email_delivery' => [
                    'enabled' => $reminder->hasEmailChannel(),
                    'sent_lead_times' => $sentLeadTimes,
                    'last_sent_at' => $lastSentAt,
                ],
            ];
        }

        $milestoneContacts = Contact::query()
            ->with(['circles', 'addresses'])
            ->where(static function ($query): void {
                $query->whereNotNull('birthday')
                    ->orWhereNotNull('anniversary');
            })
            ->get();

        foreach ($milestoneContacts as $contact) {
            $contactSummary = $this->formatContactSummary($contact);

            if ($contact->birthday !== null) {
                $next = $this->nextAnnualOccurrence($contact->birthday, $today);
                $daysDelta = $this->diffCalendarDays($today, $next);
                $age = $next->year - $contact->birthday->year;
                $title = ($age > 0 && $age <= 150) ? $this->ordinal($age).' Birthday' : 'Birthday';
                [$dueLabel, $dueBadgeClass] = $this->formatDueMeta(Reminder::STATUS_PENDING, $daysDelta);

                $items[] = [
                    'id' => 'birthday-'.$contact->id,
                    'source' => 'birthday',
                    'source_label' => 'Contact Birthday',
                    'reminder_id' => null,
                    'interaction_id' => null,
                    'contact_id' => $contact->id,
                    'contact' => $contactSummary,
                    'type' => 'Birthday',
                    'title' => $title,
                    'remind_date' => $next->toDateString(),
                    'remind_date_label' => $next->format('M j, Y'),
                    'remind_time' => null,
                    'recurrence' => 'yearly',
                    'lead_times' => ['7_days', '1_day', 'day_of'],
                    'channels' => ['in_app', 'ical'],
                    'notes' => null,
                    'status' => Reminder::STATUS_PENDING,
                    'completed_at' => null,
                    'days_delta' => $daysDelta,
                    'due_label' => $dueLabel,
                    'due_badge_class' => $dueBadgeClass,
                    'icon' => 'bi-cake2-fill',
                    'can_edit' => false,
                    'can_complete' => false,
                    'can_reopen' => false,
                    'can_delete' => false,
                    'action_url' => route('contacts.edit', $contact->id, false),
                ];
            }

            if ($contact->anniversary !== null) {
                $next = $this->nextAnnualOccurrence($contact->anniversary, $today);
                $daysDelta = $this->diffCalendarDays($today, $next);
                $years = $next->year - $contact->anniversary->year;
                $title = ($years > 0 && $years <= 150) ? $this->ordinal($years).' Anniversary' : 'Anniversary';
                [$dueLabel, $dueBadgeClass] = $this->formatDueMeta(Reminder::STATUS_PENDING, $daysDelta);

                $items[] = [
                    'id' => 'anniversary-'.$contact->id,
                    'source' => 'anniversary',
                    'source_label' => 'Contact Anniversary',
                    'reminder_id' => null,
                    'interaction_id' => null,
                    'contact_id' => $contact->id,
                    'contact' => $contactSummary,
                    'type' => 'Anniversary',
                    'title' => $title,
                    'remind_date' => $next->toDateString(),
                    'remind_date_label' => $next->format('M j, Y'),
                    'remind_time' => null,
                    'recurrence' => 'yearly',
                    'lead_times' => ['7_days', '1_day', 'day_of'],
                    'channels' => ['in_app', 'ical'],
                    'notes' => null,
                    'status' => Reminder::STATUS_PENDING,
                    'completed_at' => null,
                    'days_delta' => $daysDelta,
                    'due_label' => $dueLabel,
                    'due_badge_class' => $dueBadgeClass,
                    'icon' => 'bi-heart-fill',
                    'can_edit' => false,
                    'can_complete' => false,
                    'can_reopen' => false,
                    'can_delete' => false,
                    'action_url' => route('contacts.edit', $contact->id, false),
                ];
            }
        }

        $followups = Interaction::query()
            ->with(['contact.circles', 'contact.addresses'])
            ->whereNotNull('followup_date')
            ->get();

        foreach ($followups as $interaction) {
            if ($interaction->contact === null || $interaction->followup_date === null) {
                continue;
            }

            $daysDelta = $this->diffCalendarDays($today, $interaction->followup_date);
            [$dueLabel, $dueBadgeClass] = $this->formatDueMeta(Reminder::STATUS_PENDING, $daysDelta);
            $title = trim((string) ($interaction->followup_note ?: ($interaction->summary ?: 'Interaction Follow-Up')));

            $items[] = [
                'id' => 'followup-'.$interaction->id,
                'source' => 'followup',
                'source_label' => 'Interaction Follow-Up',
                'reminder_id' => null,
                'interaction_id' => $interaction->id,
                'contact_id' => $interaction->contact_id,
                'contact' => $this->formatContactSummary($interaction->contact),
                'type' => 'One-Time Follow-Up',
                'title' => $title,
                'remind_date' => $interaction->followup_date->toDateString(),
                'remind_date_label' => $interaction->followup_date->format('M j, Y'),
                'remind_time' => null,
                'recurrence' => 'none',
                'lead_times' => ['1_day', 'day_of'],
                'channels' => ['in_app', 'ical'],
                'notes' => $interaction->notes,
                'status' => Reminder::STATUS_PENDING,
                'completed_at' => null,
                'days_delta' => $daysDelta,
                'due_label' => $dueLabel,
                'due_badge_class' => $dueBadgeClass,
                'icon' => 'bi-bell-fill',
                'can_edit' => false,
                'can_complete' => true,
                'can_reopen' => false,
                'can_delete' => false,
                'action_url' => route('interactions.index', [], false),
            ];
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatContactSummary(Contact $contact): array
    {
        return [
            'id' => $contact->id,
            'full_name' => $contact->full_name,
            'nickname' => $contact->nickname,
            'photo_url' => $contact->photoUrl(),
            'company' => $contact->company,
            'job_title' => $contact->job_title,
            'circles' => $contact->circles->map(static fn (Circle $circle): array => [
                'id' => $circle->id,
                'name' => $circle->name,
                'color' => $circle->color,
            ])->values()->all(),
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function formatDueMeta(string $status, int $daysDelta): array
    {
        if ($status === Reminder::STATUS_COMPLETED) {
            return ['Completed', 'success'];
        }
        if ($status === Reminder::STATUS_DISMISSED) {
            return ['Dismissed', ''];
        }
        if ($daysDelta < 0) {
            return [abs($daysDelta).'d overdue', 'failed'];
        }
        if ($daysDelta === 0) {
            return ['Today', 'success'];
        }
        if ($daysDelta === 1) {
            return ['Tomorrow', 'pending'];
        }
        if ($daysDelta <= 7) {
            return ["In {$daysDelta} days", 'pending'];
        }

        return ["In {$daysDelta} days", ''];
    }

    private function iconForType(string $type): string
    {
        return match ($type) {
            'Birthday' => 'bi-cake2-fill',
            'Anniversary' => 'bi-heart-fill',
            'Custom Milestone' => 'bi-stars',
            default => 'bi-bell-fill',
        };
    }

    private function advanceDate(Carbon $date, string $recurrence): Carbon
    {
        return match ($recurrence) {
            'yearly' => $date->copy()->addYear(),
            'monthly' => $date->copy()->addMonthNoOverflow(),
            'quarterly' => $date->copy()->addMonthsNoOverflow(3),
            default => $date->copy(),
        };
    }

    private function diffCalendarDays(Carbon $from, Carbon $to): int
    {
        return (int) round($from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay(), false));
    }

    private function nextAnnualOccurrence(Carbon $originalDate, Carbon $today): Carbon
    {
        $todayDay = $today->copy()->startOfDay();
        $year = $todayDay->year;
        $month = $originalDate->month;
        $day = $originalDate->day;

        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $candidate = Carbon::create($year, $month, min($day, $daysInMonth))->startOfDay();

        if ($candidate->lt($todayDay)) {
            $nextYear = $year + 1;
            $daysInNextMonth = Carbon::create($nextYear, $month, 1)->daysInMonth;
            $candidate = Carbon::create($nextYear, $month, min($day, $daysInNextMonth))->startOfDay();
        }

        return $candidate;
    }

    private function ordinal(int $number): string
    {
        $abs = abs($number);
        $mod100 = $abs % 100;

        if ($mod100 >= 11 && $mod100 <= 13) {
            return $number.'th';
        }

        $suffix = match ($abs % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };

        return $number.$suffix;
    }

    private function escapeIcsText(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\r", "\n"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'],
            $value
        );
    }
}
