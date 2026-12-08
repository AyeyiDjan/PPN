<?php

namespace App\Services;

use App\Mail\ReminderLeadTimeMail;
use App\Models\Reminder;
use App\Models\ReminderEmailLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class ReminderEmailService
{
    public function __construct(private readonly ReminderIcsService $icsService)
    {
    }

    /**
     * Resolve the sole PPN owner recipient email and name.
     *
     * @return array{email: string, name: string}|null
     */
    public function resolveOwnerRecipient(): ?array
    {
        $owner = User::query()->orderBy('id')->first();

        $email = trim((string) ($owner?->email ?: config('ppn.owner.email', '')));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $name = trim((string) ($owner?->name ?: config('ppn.owner.name', 'Owner')));
        if ($name === '') {
            $name = 'Owner';
        }

        return [
            'email' => $email,
            'name' => $name,
        ];
    }

    public function eventStartAt(Reminder $reminder): ?Carbon
    {
        if (
            $reminder->remind_date === null
            || ! is_string($reminder->remind_time)
            || preg_match('/^\d{2}:\d{2}$/', trim($reminder->remind_time)) !== 1
        ) {
            return null;
        }

        $timezone = (string) config('app.timezone', 'UTC');

        return Carbon::createFromFormat(
            'Y-m-d H:i',
            $reminder->remind_date->toDateString().' '.trim($reminder->remind_time),
            $timezone
        ) ?: null;
    }

    /**
     * Determine which lead times match the given instant for a reminder.
     *
     * @return list<string>
     */
    public function matchingLeadTimesForMoment(
        Reminder $reminder,
        Carbon $now,
        bool $ignoreDailyDigestHour = false
    ): array {
        if (
            $reminder->status !== Reminder::STATUS_PENDING
            || $reminder->remind_date === null
            || ! $reminder->hasEmailChannel()
            || $reminder->contact === null
        ) {
            return [];
        }

        $leadTimes = is_array($reminder->lead_times) ? $reminder->lead_times : [];
        if ($leadTimes === []) {
            return [];
        }

        $timezone = (string) config('app.timezone', 'UTC');
        $nowLocal = $now->copy()->setTimezone($timezone);
        $eventStart = $this->eventStartAt($reminder);
        $occurrenceDate = $reminder->remind_date->toDateString();

        $matches = [];
        $dueTimed = null;

        if ($eventStart !== null) {
            // Check ascending minutes (15_mins before 1_hour) so closest wins if multiple overlap.
            $orderedMinutes = Reminder::LEAD_TIME_MINUTES;
            asort($orderedMinutes);

            foreach ($orderedMinutes as $leadTime => $minutes) {
                if (! in_array($leadTime, $leadTimes, true)) {
                    continue;
                }

                $triggerAt = $eventStart->copy()->subMinutes($minutes);
                if ($nowLocal->greaterThanOrEqualTo($triggerAt) && $nowLocal->lessThanOrEqualTo($eventStart)) {
                    $dueTimed = $leadTime;

                    break;
                }
            }

            if ($dueTimed !== null) {
                $matches[] = $dueTimed;
            }
        }

        $digestHour = (int) config('ppn.reminders.daily_digest_hour', 8);
        if ($ignoreDailyDigestHour || $nowLocal->hour >= $digestHour) {
            $todayDay = $nowLocal->copy()->startOfDay();
            $remindDay = $reminder->remind_date->copy()->startOfDay();
            $daysUntil = (int) round($todayDay->diffInDays($remindDay, false));

            foreach (Reminder::LEAD_TIME_DAYS as $leadTime => $leadDays) {
                if ($daysUntil !== $leadDays || ! in_array($leadTime, $leadTimes, true)) {
                    continue;
                }

                if ($leadTime === 'day_of' && $eventStart !== null) {
                    if ($nowLocal->greaterThan($eventStart)) {
                        continue;
                    }

                    if ($dueTimed !== null || $this->hasAnyTimedLeadTimeSent($reminder, $occurrenceDate)) {
                        continue;
                    }
                }

                $matches[] = $leadTime;
            }
        }

        return $matches;
    }

    public function matchingLeadTimeForDate(Reminder $reminder, Carbon $today): ?string
    {
        return $this->matchingLeadTimesForMoment($reminder, $today, true)[0] ?? null;
    }

    public function hasAlreadySent(Reminder $reminder, string $occurrenceDate, string $leadTime): bool
    {
        return ReminderEmailLog::query()
            ->where('reminder_id', $reminder->id)
            ->where('occurrence_date', $occurrenceDate)
            ->where('lead_time', $leadTime)
            ->where('status', ReminderEmailLog::STATUS_SENT)
            ->exists();
    }

    private function hasAnyTimedLeadTimeSent(Reminder $reminder, string $occurrenceDate): bool
    {
        return ReminderEmailLog::query()
            ->where('reminder_id', $reminder->id)
            ->where('occurrence_date', $occurrenceDate)
            ->whereIn('lead_time', array_keys(Reminder::LEAD_TIME_MINUTES))
            ->where('status', ReminderEmailLog::STATUS_SENT)
            ->exists();
    }

    /**
     * Process all pending reminders whose lead times fall on $now.
     *
     * @return array<string, mixed>
     */
    public function sendDueEmails(?Carbon $now = null, bool $dryRun = false, bool $ignoreDailyDigestHour = false): array
    {
        $targetNow = ($now ?? Carbon::now())->copy();
        $timezone = (string) config('app.timezone', 'UTC');
        $targetLocal = $targetNow->copy()->setTimezone($timezone);

        $reminders = Reminder::query()
            ->with(['contact.circles'])
            ->where('status', Reminder::STATUS_PENDING)
            ->orderBy('remind_date')
            ->orderBy('id')
            ->get();

        $summary = [
            'date' => $targetLocal->toDateString(),
            'evaluated_at' => $targetLocal->toIso8601String(),
            'checked' => $reminders->count(),
            'due' => 0,
            'sent' => 0,
            'skipped' => 0,
            'failed' => 0,
            'owner_missing' => false,
            'items' => [],
        ];

        $ownerResolved = false;
        $owner = null;

        foreach ($reminders as $reminder) {
            $matchingLeadTimes = $this->matchingLeadTimesForMoment($reminder, $targetLocal, $ignoreDailyDigestHour);
            if ($matchingLeadTimes === []) {
                continue;
            }

            $occurrenceDate = $reminder->remind_date->toDateString();

            foreach ($matchingLeadTimes as $leadTime) {
                if ($this->hasAlreadySent($reminder, $occurrenceDate, $leadTime)) {
                    $summary['skipped']++;
                    $summary['items'][] = [
                        'reminder_id' => $reminder->id,
                        'title' => $reminder->title,
                        'contact' => $reminder->contact?->full_name,
                        'occurrence_date' => $occurrenceDate,
                        'lead_time' => $leadTime,
                        'status' => 'skipped',
                        'error' => null,
                    ];

                    continue;
                }

                $summary['due']++;

                if ($dryRun) {
                    $summary['items'][] = [
                        'reminder_id' => $reminder->id,
                        'title' => $reminder->title,
                        'contact' => $reminder->contact?->full_name,
                        'occurrence_date' => $occurrenceDate,
                        'lead_time' => $leadTime,
                        'status' => 'would_send',
                        'error' => null,
                    ];

                    continue;
                }

                if (! $ownerResolved) {
                    $owner = $this->resolveOwnerRecipient();
                    $ownerResolved = true;
                }

                if ($owner === null) {
                    $summary['owner_missing'] = true;
                    $summary['failed']++;
                    $summary['items'][] = [
                        'reminder_id' => $reminder->id,
                        'title' => $reminder->title,
                        'contact' => $reminder->contact?->full_name,
                        'occurrence_date' => $occurrenceDate,
                        'lead_time' => $leadTime,
                        'status' => 'failed',
                        'error' => 'Owner email recipient is not configured.',
                    ];

                    continue;
                }

                $delivery = $this->deliverReminderEmail($reminder, $leadTime, $leadTime, $owner);
                if ($delivery['sent']) {
                    $summary['sent']++;
                } else {
                    $summary['failed']++;
                }

                $summary['items'][] = [
                    'reminder_id' => $reminder->id,
                    'title' => $reminder->title,
                    'contact' => $reminder->contact?->full_name,
                    'occurrence_date' => $occurrenceDate,
                    'lead_time' => $leadTime,
                    'status' => $delivery['sent'] ? 'sent' : 'failed',
                    'error' => $delivery['error'],
                ];
            }
        }

        return $summary;
    }

    /**
     * Immediately evaluate and send if now matches one of this reminder's lead times.
     *
     * @return array{triggered: bool, sent: bool, lead_time: ?string, skipped: bool, recipient: ?string, error: ?string}
     */
    public function sendDueForReminder(Reminder $reminder, ?Carbon $now = null): array
    {
        $reminder->loadMissing('contact.circles');
        $targetNow = ($now ?? Carbon::now())->copy();
        $matches = $this->matchingLeadTimesForMoment($reminder, $targetNow, true);
        $leadTime = $matches[0] ?? null;

        if ($leadTime === null) {
            return [
                'triggered' => false,
                'sent' => false,
                'lead_time' => null,
                'skipped' => false,
                'recipient' => null,
                'error' => null,
            ];
        }

        $occurrenceDate = $reminder->remind_date->toDateString();
        if ($this->hasAlreadySent($reminder, $occurrenceDate, $leadTime)) {
            return [
                'triggered' => false,
                'sent' => false,
                'lead_time' => $leadTime,
                'skipped' => true,
                'recipient' => null,
                'error' => null,
            ];
        }

        $owner = $this->resolveOwnerRecipient();
        if ($owner === null) {
            return [
                'triggered' => true,
                'sent' => false,
                'lead_time' => $leadTime,
                'skipped' => false,
                'recipient' => null,
                'error' => 'Owner email recipient is not configured.',
            ];
        }

        $delivery = $this->deliverReminderEmail($reminder, $leadTime, $leadTime, $owner);

        return [
            'triggered' => true,
            'sent' => $delivery['sent'],
            'lead_time' => $leadTime,
            'skipped' => false,
            'recipient' => $owner['email'],
            'error' => $delivery['error'],
        ];
    }

    /**
     * Send an on-demand reminder email with attached .ics calendar invite.
     *
     * @return array{sent: bool, recipient: ?string, lead_time: string, error: ?string}
     */
    public function sendNow(Reminder $reminder, ?Carbon $now = null): array
    {
        $reminder->loadMissing('contact.circles');
        $owner = $this->resolveOwnerRecipient();

        if ($owner === null) {
            return [
                'sent' => false,
                'recipient' => null,
                'lead_time' => ReminderEmailLog::LEAD_TIME_MANUAL,
                'error' => 'Owner email recipient is not configured.',
            ];
        }

        $timezone = (string) config('app.timezone', 'UTC');
        $targetLocal = ($now ?? Carbon::now())->copy()->setTimezone($timezone);
        $displayLeadTime = ReminderEmailLog::LEAD_TIME_MANUAL;
        $eventStart = $this->eventStartAt($reminder);

        if ($eventStart !== null) {
            if (
                $targetLocal->greaterThanOrEqualTo($eventStart->copy()->subMinutes(15))
                && $targetLocal->lessThanOrEqualTo($eventStart)
            ) {
                $displayLeadTime = '15_mins';
            } elseif (
                $targetLocal->greaterThanOrEqualTo($eventStart->copy()->subMinutes(60))
                && $targetLocal->lessThanOrEqualTo($eventStart)
            ) {
                $displayLeadTime = '1_hour';
            }
        }

        if ($displayLeadTime === ReminderEmailLog::LEAD_TIME_MANUAL && $reminder->remind_date !== null) {
            $daysUntil = (int) round($targetLocal->copy()->startOfDay()->diffInDays($reminder->remind_date->copy()->startOfDay(), false));
            foreach (Reminder::LEAD_TIME_DAYS as $candidate => $leadDays) {
                if ($daysUntil === $leadDays) {
                    $displayLeadTime = $candidate;

                    break;
                }
            }
        }

        $delivery = $this->deliverReminderEmail(
            $reminder,
            $displayLeadTime,
            ReminderEmailLog::LEAD_TIME_MANUAL,
            $owner
        );

        return [
            'sent' => $delivery['sent'],
            'recipient' => $owner['email'],
            'lead_time' => ReminderEmailLog::LEAD_TIME_MANUAL,
            'error' => $delivery['error'],
        ];
    }

    /**
     * @param  array{email: string, name: string}  $owner
     * @return array{sent: bool, error: ?string}
     */
    private function deliverReminderEmail(
        Reminder $reminder,
        string $displayLeadTime,
        string $logLeadTime,
        array $owner
    ): array {
        $occurrenceDate = $reminder->remind_date?->toDateString() ?? Carbon::today()->toDateString();

        try {
            $icsContent = $this->icsService->buildInvite($reminder, $owner['email'], $owner['name']);
            $icsFilename = $this->icsService->buildFilename($reminder);

            Mail::to($owner['email'], $owner['name'])->send(new ReminderLeadTimeMail(
                reminder: $reminder,
                leadTime: $displayLeadTime,
                ownerName: $owner['name'],
                ownerEmail: $owner['email'],
                icsContent: $icsContent,
                icsFilename: $icsFilename,
            ));

            ReminderEmailLog::query()->updateOrCreate(
                [
                    'reminder_id' => $reminder->id,
                    'occurrence_date' => $occurrenceDate,
                    'lead_time' => $logLeadTime,
                ],
                [
                    'recipient_email' => $owner['email'],
                    'status' => ReminderEmailLog::STATUS_SENT,
                    'sent_at' => now(),
                    'error_message' => null,
                ]
            );

            return [
                'sent' => true,
                'error' => null,
            ];
        } catch (Throwable $exception) {
            Log::warning('Failed to send reminder email.', [
                'reminder_id' => $reminder->id,
                'lead_time' => $logLeadTime,
                'recipient' => $owner['email'],
                'exception' => $exception->getMessage(),
            ]);

            ReminderEmailLog::query()->updateOrCreate(
                [
                    'reminder_id' => $reminder->id,
                    'occurrence_date' => $occurrenceDate,
                    'lead_time' => $logLeadTime,
                ],
                [
                    'recipient_email' => $owner['email'],
                    'status' => ReminderEmailLog::STATUS_FAILED,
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
