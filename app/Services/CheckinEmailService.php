<?php

namespace App\Services;

use App\Mail\CheckinReminderMail;
use App\Mail\WeeklyCheckinDigestMail;
use App\Models\CheckinEmailLog;
use App\Models\Contact;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class CheckinEmailService
{
    public function __construct(
        private readonly ReconnectQueueService $reconnectQueueService,
        private readonly ReminderEmailService $reminderEmailService,
        private readonly CheckinIcsService $icsService,
    ) {
    }

    /**
     * Send the weekly list of overdue + next-7-days check-ins on Monday morning (or when forced).
     *
     * @return array<string, mixed>
     */
    public function sendWeeklyDigest(?Carbon $now = null, bool $dryRun = false, bool $force = false): array
    {
        $timezone = (string) config('app.timezone', 'UTC');
        $nowLocal = ($now ?? Carbon::now())->copy()->setTimezone($timezone);
        $weekKey = $nowLocal->format('o-\WW');
        $kind = $force ? CheckinEmailLog::KIND_MANUAL_DIGEST : CheckinEmailLog::KIND_WEEKLY_DIGEST;
        $dedupKey = "{$kind}:{$weekKey}";

        if (! $force) {
            $targetDay = (int) config('ppn.checkins.weekly_digest_day', 1);
            $targetHour = (int) config('ppn.checkins.weekly_digest_hour', 8);

            if ($nowLocal->dayOfWeekIso !== $targetDay || $nowLocal->hour < $targetHour) {
                return [
                    'due' => false,
                    'sent' => false,
                    'skipped' => false,
                    'empty' => false,
                    'would_send' => false,
                    'count' => 0,
                    'week_key' => $weekKey,
                    'recipient' => null,
                    'owner_missing' => false,
                    'error' => null,
                ];
            }

            $alreadySent = CheckinEmailLog::query()
                ->where('dedup_key', $dedupKey)
                ->where('status', CheckinEmailLog::STATUS_SENT)
                ->exists();

            if ($alreadySent) {
                return [
                    'due' => false,
                    'sent' => false,
                    'skipped' => true,
                    'empty' => false,
                    'would_send' => false,
                    'count' => 0,
                    'week_key' => $weekKey,
                    'recipient' => null,
                    'owner_missing' => false,
                    'error' => null,
                ];
            }
        }

        $items = $this->reconnectQueueService->listDueAndUpcoming(7, $nowLocal->copy()->startOfDay());

        if ($items === []) {
            return [
                'due' => false,
                'sent' => false,
                'skipped' => false,
                'empty' => true,
                'would_send' => false,
                'count' => 0,
                'week_key' => $weekKey,
                'recipient' => null,
                'owner_missing' => false,
                'error' => null,
            ];
        }

        usort($items, static function (array $a, array $b): int {
            $aDelta = (int) ($a['days_delta'] ?? 0);
            $bDelta = (int) ($b['days_delta'] ?? 0);
            if ($aDelta !== $bDelta) {
                return $aDelta <=> $bDelta;
            }

            return strcasecmp((string) ($a['full_name'] ?? ''), (string) ($b['full_name'] ?? ''));
        });

        $overdueItems = array_values(array_filter(
            $items,
            static fn (array $item): bool => (int) ($item['days_delta'] ?? 0) < 0
        ));
        $upcomingItems = array_values(array_filter(
            $items,
            static fn (array $item): bool => (int) ($item['days_delta'] ?? 0) >= 0
        ));

        $totalCount = count($items);
        $weekRangeLabel = $nowLocal->format('M j').' – '.$nowLocal->copy()->addDays(7)->format('M j, Y');

        if ($dryRun) {
            return [
                'due' => true,
                'sent' => false,
                'skipped' => false,
                'empty' => false,
                'would_send' => true,
                'count' => $totalCount,
                'week_key' => $weekKey,
                'recipient' => null,
                'owner_missing' => false,
                'error' => null,
            ];
        }

        $owner = $this->reminderEmailService->resolveOwnerRecipient();
        if ($owner === null) {
            return [
                'due' => true,
                'sent' => false,
                'skipped' => false,
                'empty' => false,
                'would_send' => false,
                'count' => $totalCount,
                'week_key' => $weekKey,
                'recipient' => null,
                'owner_missing' => true,
                'error' => 'Owner email recipient is not configured.',
            ];
        }

        try {
            Mail::to($owner['email'], $owner['name'])->send(new WeeklyCheckinDigestMail(
                ownerName: $owner['name'],
                weekRangeLabel: $weekRangeLabel,
                overdueItems: $overdueItems,
                upcomingItems: $upcomingItems,
                totalCount: $totalCount,
            ));

            CheckinEmailLog::query()->updateOrCreate(
                ['dedup_key' => $dedupKey],
                [
                    'contact_id' => null,
                    'kind' => $kind,
                    'period_key' => $weekKey,
                    'recipient_email' => $owner['email'],
                    'status' => CheckinEmailLog::STATUS_SENT,
                    'sent_at' => now(),
                    'error_message' => null,
                ]
            );

            return [
                'due' => true,
                'sent' => true,
                'skipped' => false,
                'empty' => false,
                'would_send' => false,
                'count' => $totalCount,
                'week_key' => $weekKey,
                'recipient' => $owner['email'],
                'owner_missing' => false,
                'error' => null,
            ];
        } catch (Throwable $exception) {
            Log::warning('Failed to send weekly check-in digest email.', [
                'week_key' => $weekKey,
                'recipient' => $owner['email'],
                'exception' => $exception->getMessage(),
            ]);

            CheckinEmailLog::query()->updateOrCreate(
                ['dedup_key' => $dedupKey],
                [
                    'contact_id' => null,
                    'kind' => $kind,
                    'period_key' => $weekKey,
                    'recipient_email' => $owner['email'],
                    'status' => CheckinEmailLog::STATUS_FAILED,
                    'sent_at' => null,
                    'error_message' => Str::limit($exception->getMessage(), 1000),
                ]
            );

            return [
                'due' => true,
                'sent' => false,
                'skipped' => false,
                'empty' => false,
                'would_send' => false,
                'count' => $totalCount,
                'week_key' => $weekKey,
                'recipient' => $owner['email'],
                'owner_missing' => false,
                'error' => $exception->getMessage(),
            ];
        }
    }

    /**
     * Determine which individual check-in reminder kinds match $now for a contact.
     *
     * @return list<string>
     */
    public function matchingIndividualKindsForMoment(
        Contact $contact,
        Carbon $now,
        bool $ignoreDailyDigestHour = false
    ): array {
        if (! $contact->cadence_enabled) {
            return [];
        }

        $checkinStart = $contact->effectiveNextCheckinAt();
        if ($checkinStart === null) {
            return [];
        }

        $timezone = (string) config('app.timezone', 'UTC');
        $nowLocal = $now->copy()->setTimezone($timezone);
        $occurrenceDate = $checkinStart->toDateString();

        $matches = [];
        $dueTimed = null;

        $timedOffsets = [
            CheckinEmailLog::KIND_FIFTEEN_MINS => 15,
            CheckinEmailLog::KIND_ONE_HOUR => 60,
        ];

        foreach ($timedOffsets as $kind => $minutes) {
            $triggerAt = $checkinStart->copy()->subMinutes($minutes);
            if ($nowLocal->greaterThanOrEqualTo($triggerAt) && $nowLocal->lessThanOrEqualTo($checkinStart)) {
                $dueTimed = $kind;

                break;
            }
        }

        if ($dueTimed !== null) {
            $matches[] = $dueTimed;
        }

        $dailyDigestHour = (int) config('ppn.checkins.daily_digest_hour', 8);
        if (
            ($ignoreDailyDigestHour || $nowLocal->hour >= $dailyDigestHour)
            && $nowLocal->toDateString() === $occurrenceDate
            && $nowLocal->lessThanOrEqualTo($checkinStart)
        ) {
            if ($dueTimed === null && ! $this->hasAnyTimedKindSent($contact, $occurrenceDate)) {
                $matches[] = CheckinEmailLog::KIND_DAY_OF;
            }
        }

        return $matches;
    }

    /**
     * Send individual day-of, 1-hour, and 15-minute check-in reminders due at $now.
     *
     * @return array<string, mixed>
     */
    public function sendDueIndividualReminders(
        ?Carbon $now = null,
        bool $dryRun = false,
        bool $ignoreDailyDigestHour = false
    ): array {
        $timezone = (string) config('app.timezone', 'UTC');
        $nowLocal = ($now ?? Carbon::now())->copy()->setTimezone($timezone);

        $contacts = Contact::query()
            ->with(['circles', 'phones', 'emails', 'addresses'])
            ->where('cadence_enabled', true)
            ->orderBy('id')
            ->get();

        $summary = [
            'date' => $nowLocal->toDateString(),
            'evaluated_at' => $nowLocal->toIso8601String(),
            'checked' => $contacts->count(),
            'due' => 0,
            'sent' => 0,
            'skipped' => 0,
            'failed' => 0,
            'owner_missing' => false,
            'items' => [],
        ];

        $ownerResolved = false;
        $owner = null;

        foreach ($contacts as $contact) {
            $kinds = $this->matchingIndividualKindsForMoment($contact, $nowLocal, $ignoreDailyDigestHour);
            if ($kinds === []) {
                continue;
            }

            $checkinStart = $contact->effectiveNextCheckinAt();
            if ($checkinStart === null) {
                continue;
            }

            $occurrenceDate = $checkinStart->toDateString();

            foreach ($kinds as $kind) {
                $dedupKey = "contact:{$contact->id}:{$kind}:{$occurrenceDate}";

                $alreadySent = CheckinEmailLog::query()
                    ->where('dedup_key', $dedupKey)
                    ->where('status', CheckinEmailLog::STATUS_SENT)
                    ->exists();

                if ($alreadySent) {
                    $summary['skipped']++;
                    $summary['items'][] = [
                        'contact_id' => $contact->id,
                        'contact' => $contact->full_name,
                        'occurrence_date' => $occurrenceDate,
                        'kind' => $kind,
                        'status' => 'skipped',
                        'error' => null,
                    ];

                    continue;
                }

                $summary['due']++;

                if ($dryRun) {
                    $summary['items'][] = [
                        'contact_id' => $contact->id,
                        'contact' => $contact->full_name,
                        'occurrence_date' => $occurrenceDate,
                        'kind' => $kind,
                        'status' => 'would_send',
                        'error' => null,
                    ];

                    continue;
                }

                if (! $ownerResolved) {
                    $owner = $this->reminderEmailService->resolveOwnerRecipient();
                    $ownerResolved = true;
                }

                if ($owner === null) {
                    $summary['owner_missing'] = true;
                    $summary['failed']++;
                    $summary['items'][] = [
                        'contact_id' => $contact->id,
                        'contact' => $contact->full_name,
                        'occurrence_date' => $occurrenceDate,
                        'kind' => $kind,
                        'status' => 'failed',
                        'error' => 'Owner email recipient is not configured.',
                    ];

                    continue;
                }

                $delivery = $this->deliverIndividualEmail(
                    $contact,
                    $checkinStart,
                    $kind,
                    $kind,
                    $dedupKey,
                    $owner,
                    $nowLocal->copy()->startOfDay()
                );

                if ($delivery['sent']) {
                    $summary['sent']++;
                } else {
                    $summary['failed']++;
                }

                $summary['items'][] = [
                    'contact_id' => $contact->id,
                    'contact' => $contact->full_name,
                    'occurrence_date' => $occurrenceDate,
                    'kind' => $kind,
                    'status' => $delivery['sent'] ? 'sent' : 'failed',
                    'error' => $delivery['error'],
                ];
            }
        }

        return $summary;
    }

    /**
     * Send an on-demand individual check-in email with .ics invite for a contact.
     *
     * @return array{sent: bool, recipient: ?string, kind: string, error: ?string}
     */
    public function sendNowForContact(Contact $contact, ?Carbon $now = null): array
    {
        $contact->loadMissing(['circles', 'phones', 'emails', 'addresses']);

        if (! $contact->cadence_enabled) {
            return [
                'sent' => false,
                'recipient' => null,
                'kind' => CheckinEmailLog::KIND_MANUAL,
                'error' => 'Contact check-in cadence is paused.',
            ];
        }

        $checkinStart = $contact->effectiveNextCheckinAt();
        if ($checkinStart === null) {
            return [
                'sent' => false,
                'recipient' => null,
                'kind' => CheckinEmailLog::KIND_MANUAL,
                'error' => 'Contact does not have a scheduled check-in date.',
            ];
        }

        $owner = $this->reminderEmailService->resolveOwnerRecipient();
        if ($owner === null) {
            return [
                'sent' => false,
                'recipient' => null,
                'kind' => CheckinEmailLog::KIND_MANUAL,
                'error' => 'Owner email recipient is not configured.',
            ];
        }

        $timezone = (string) config('app.timezone', 'UTC');
        $nowLocal = ($now ?? Carbon::now())->copy()->setTimezone($timezone);
        $occurrenceDate = $checkinStart->toDateString();

        $displayKind = CheckinEmailLog::KIND_MANUAL;
        if (
            $nowLocal->greaterThanOrEqualTo($checkinStart->copy()->subMinutes(15))
            && $nowLocal->lessThanOrEqualTo($checkinStart)
        ) {
            $displayKind = CheckinEmailLog::KIND_FIFTEEN_MINS;
        } elseif (
            $nowLocal->greaterThanOrEqualTo($checkinStart->copy()->subMinutes(60))
            && $nowLocal->lessThanOrEqualTo($checkinStart)
        ) {
            $displayKind = CheckinEmailLog::KIND_ONE_HOUR;
        } elseif ($nowLocal->toDateString() === $occurrenceDate) {
            $displayKind = CheckinEmailLog::KIND_DAY_OF;
        }

        $dedupKey = "contact:{$contact->id}:".CheckinEmailLog::KIND_MANUAL.":{$occurrenceDate}";
        $delivery = $this->deliverIndividualEmail(
            $contact,
            $checkinStart,
            $displayKind,
            CheckinEmailLog::KIND_MANUAL,
            $dedupKey,
            $owner,
            $nowLocal->copy()->startOfDay()
        );

        return [
            'sent' => $delivery['sent'],
            'recipient' => $owner['email'],
            'kind' => CheckinEmailLog::KIND_MANUAL,
            'error' => $delivery['error'],
        ];
    }

    /**
     * Run both weekly digest evaluation and individual check-in reminder evaluation.
     *
     * @return array<string, mixed>
     */
    public function processScheduled(
        ?Carbon $now = null,
        bool $dryRun = false,
        bool $ignoreDailyDigestHour = false,
        bool $forceWeekly = false
    ): array {
        $weekly = $this->sendWeeklyDigest($now, $dryRun, $forceWeekly);
        $individual = $this->sendDueIndividualReminders($now, $dryRun, $ignoreDailyDigestHour);

        return [
            'weekly' => $weekly,
            'individual' => $individual,
            'owner_missing' => (bool) ($weekly['owner_missing'] || $individual['owner_missing']),
        ];
    }

    private function hasAnyTimedKindSent(Contact $contact, string $occurrenceDate): bool
    {
        return CheckinEmailLog::query()
            ->where('contact_id', $contact->id)
            ->where('period_key', $occurrenceDate)
            ->whereIn('kind', [CheckinEmailLog::KIND_ONE_HOUR, CheckinEmailLog::KIND_FIFTEEN_MINS])
            ->where('status', CheckinEmailLog::STATUS_SENT)
            ->exists();
    }

    /**
     * @param  array{email: string, name: string}  $owner
     * @return array{sent: bool, error: ?string}
     */
    private function deliverIndividualEmail(
        Contact $contact,
        Carbon $checkinStart,
        string $displayKind,
        string $logKind,
        string $dedupKey,
        array $owner,
        Carbon $today
    ): array {
        $occurrenceDate = $checkinStart->toDateString();

        try {
            $queueItem = $this->reconnectQueueService->formatQueueItem($contact, $today);
            $icsContent = $this->icsService->buildInvite($contact, $checkinStart, $owner['email'], $owner['name']);
            $icsFilename = $this->icsService->buildFilename($contact, $checkinStart);

            Mail::to($owner['email'], $owner['name'])->send(new CheckinReminderMail(
                contact: $contact,
                queueItem: $queueItem,
                kind: $displayKind,
                checkinStart: $checkinStart,
                ownerName: $owner['name'],
                ownerEmail: $owner['email'],
                icsContent: $icsContent,
                icsFilename: $icsFilename,
            ));

            CheckinEmailLog::query()->updateOrCreate(
                ['dedup_key' => $dedupKey],
                [
                    'contact_id' => $contact->id,
                    'kind' => $logKind,
                    'period_key' => $occurrenceDate,
                    'recipient_email' => $owner['email'],
                    'status' => CheckinEmailLog::STATUS_SENT,
                    'sent_at' => now(),
                    'error_message' => null,
                ]
            );

            return [
                'sent' => true,
                'error' => null,
            ];
        } catch (Throwable $exception) {
            Log::warning('Failed to send check-in reminder email.', [
                'contact_id' => $contact->id,
                'kind' => $logKind,
                'recipient' => $owner['email'],
                'exception' => $exception->getMessage(),
            ]);

            CheckinEmailLog::query()->updateOrCreate(
                ['dedup_key' => $dedupKey],
                [
                    'contact_id' => $contact->id,
                    'kind' => $logKind,
                    'period_key' => $occurrenceDate,
                    'recipient_email' => $owner['email'],
                    'status' => CheckinEmailLog::STATUS_FAILED,
                    'sent_at' => null,
                    'error_message' => Str::limit($exception->getMessage(), 1000),
                ]
            );

            return [
                'sent' => false,
                'error' => $exception->getMessage(),
            ];
        }
    }
}

