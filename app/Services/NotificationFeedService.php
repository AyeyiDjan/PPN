<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class NotificationFeedService
{
    public function __construct(
        private readonly ReminderService $reminderService,
        private readonly ReconnectQueueService $reconnectQueueService
    ) {
    }

    /**
     * Build the combined notification bell feed covering overdue + next-N-day reminders and check-ins.
     *
     * @return array<string, mixed>
     */
    public function buildFeed(int $limit = 30, int $upcomingDays = 7, ?Carbon $today = null): array
    {
        $limit = max(1, min(100, $limit));
        $upcomingDays = max(1, min(30, $upcomingDays));
        $today = ($today ?? Carbon::today())->copy()->startOfDay();

        $reminders = $this->reminderService->listDueAndUpcoming($upcomingDays, $today);
        $checkins = $this->reconnectQueueService->listDueAndUpcoming($upcomingDays, $today);

        $items = [];
        $summary = [
            'total' => 0,
            'overdue' => 0,
            'upcoming' => 0,
            'reminders_total' => 0,
            'reminders_overdue' => 0,
            'reminders_upcoming' => 0,
            'checkins_total' => 0,
            'checkins_overdue' => 0,
            'checkins_upcoming' => 0,
            'badge_count' => 0,
            'badge_variant' => 'none',
            'window_days' => $upcomingDays,
        ];

        foreach ($reminders as $reminder) {
            $item = $this->normalizeReminder($reminder);
            $items[] = $item;
            $summary['total']++;
            $summary['reminders_total']++;
            if ($item['is_overdue']) {
                $summary['overdue']++;
                $summary['reminders_overdue']++;
            } else {
                $summary['upcoming']++;
                $summary['reminders_upcoming']++;
            }
        }

        foreach ($checkins as $checkin) {
            $item = $this->normalizeCheckin($checkin);
            $items[] = $item;
            $summary['total']++;
            $summary['checkins_total']++;
            if ($item['is_overdue']) {
                $summary['overdue']++;
                $summary['checkins_overdue']++;
            } else {
                $summary['upcoming']++;
                $summary['checkins_upcoming']++;
            }
        }

        $summary['badge_count'] = $summary['total'];
        $summary['badge_variant'] = $summary['overdue'] > 0
            ? 'overdue'
            : ($summary['upcoming'] > 0 ? 'upcoming' : 'none');

        usort($items, static function (array $a, array $b): int {
            if ($a['days_delta'] !== $b['days_delta']) {
                return $a['days_delta'] <=> $b['days_delta'];
            }

            $aCatRank = $a['category'] === 'reminder' ? 0 : 1;
            $bCatRank = $b['category'] === 'reminder' ? 0 : 1;
            if ($aCatRank !== $bCatRank) {
                return $aCatRank <=> $bCatRank;
            }

            $subjectCmp = strcasecmp((string) $a['subject'], (string) $b['subject']);
            if ($subjectCmp !== 0) {
                return $subjectCmp;
            }

            return strcmp((string) $a['id'], (string) $b['id']);
        });

        return [
            'items' => array_slice($items, 0, $limit),
            'summary' => $summary,
        ];
    }

    /**
     * @param  array<string, mixed>  $reminder
     * @return array<string, mixed>
     */
    private function normalizeReminder(array $reminder): array
    {
        $daysDelta = (int) ($reminder['days_delta'] ?? 0);
        $isOverdue = $daysDelta < 0;
        $urgency = $isOverdue ? 'overdue' : ($daysDelta === 0 ? 'today' : 'upcoming');
        $source = (string) ($reminder['source'] ?? 'reminder');
        $subtype = $isOverdue ? 'overdue_reminder' : $source;

        $contact = is_array($reminder['contact'] ?? null) ? $reminder['contact'] : [];
        $contactName = trim((string) ($contact['full_name'] ?? ''));
        $title = trim((string) ($reminder['title'] ?? ''));
        $date = (string) ($reminder['remind_date'] ?? '');
        $time = isset($reminder['remind_time']) && trim((string) $reminder['remind_time']) !== ''
            ? trim((string) $reminder['remind_time'])
            : null;

        if ($source === 'birthday') {
            $prefix = $daysDelta === 0 ? 'Birthday today:' : 'Upcoming birthday:';
            $subject = $contactName !== '' ? $contactName : ($title !== '' ? $title : 'Contact');
            $detail = $title;
            $icon = 'bi-cake2-fill';
            $iconBg = 'bg-success text-white';
            $url = '/reminders?view=week';
        } elseif ($source === 'anniversary') {
            $prefix = $daysDelta === 0 ? 'Anniversary today:' : 'Upcoming anniversary:';
            $subject = $contactName !== '' ? $contactName : ($title !== '' ? $title : 'Contact');
            $detail = $title;
            $icon = 'bi-heart-fill';
            $iconBg = 'bg-warning text-dark';
            $url = '/reminders?view=week';
        } elseif ($source === 'followup') {
            $prefix = $isOverdue
                ? 'Overdue follow-up:'
                : ($daysDelta === 0 ? 'Follow-up today:' : 'Upcoming follow-up:');
            $subject = $contactName !== '' ? $contactName : ($title !== '' ? $title : 'Contact');
            $detail = $contactName !== '' ? $title : null;
            $icon = 'bi-reply-fill';
            $iconBg = $isOverdue ? 'bg-danger text-white' : 'bg-primary text-white';
            $url = $isOverdue ? '/reminders?view=overdue' : '/reminders?view=week';
        } else {
            $prefix = $isOverdue
                ? 'Overdue reminder:'
                : ($daysDelta === 0 ? 'Reminder today:' : 'Upcoming reminder:');
            $subject = $contactName !== '' ? $contactName : ($title !== '' ? $title : 'Reminder');
            $detail = $contactName !== '' ? $title : (string) ($reminder['type'] ?? 'Reminder');
            $icon = (string) ($reminder['icon'] ?? 'bi-bell-fill');
            $iconBg = $isOverdue ? 'bg-danger text-white' : 'bg-primary text-white';
            $url = $isOverdue ? '/reminders?view=overdue' : '/reminders?view=week';
        }

        return [
            'id' => 'reminder:'.$reminder['id'].':'.$date,
            'category' => 'reminder',
            'subtype' => $subtype,
            'urgency' => $urgency,
            'is_overdue' => $isOverdue,
            'days_delta' => $daysDelta,
            'prefix' => $prefix,
            'subject' => $subject,
            'detail' => $detail !== '' ? $detail : null,
            'date' => $date,
            'time_label' => $this->formatTimeLabel($daysDelta, $date, $time),
            'icon' => $icon,
            'icon_bg' => $iconBg,
            'url' => $url,
            'contact_id' => $reminder['contact_id'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $checkin
     * @return array<string, mixed>
     */
    private function normalizeCheckin(array $checkin): array
    {
        $daysDelta = (int) ($checkin['days_delta'] ?? 0);
        $isOverdue = $daysDelta < 0;
        $urgency = $isOverdue ? 'overdue' : ($daysDelta === 0 ? 'today' : 'upcoming');
        $date = (string) ($checkin['next_checkin_date'] ?? '');

        $circleNames = array_values(array_filter(array_map(
            static fn (array $c): string => trim((string) ($c['name'] ?? '')),
            is_array($checkin['circles'] ?? null) ? $checkin['circles'] : []
        )));

        $cadenceDays = $checkin['cadence_days'] ?? null;
        $detailParts = [];
        if ($circleNames !== []) {
            $detailParts[] = implode(', ', $circleNames);
        }
        if ($cadenceDays !== null) {
            $detailParts[] = 'Every '.$cadenceDays.'d';
        }

        $prefix = $isOverdue
            ? 'Overdue check-in:'
            : ($daysDelta === 0 ? 'Check-in due today:' : 'Upcoming check-in:');

        return [
            'id' => 'checkin:'.$checkin['contact_id'].':'.$date,
            'category' => 'checkin',
            'subtype' => $isOverdue ? 'overdue_checkin' : 'upcoming_checkin',
            'urgency' => $urgency,
            'is_overdue' => $isOverdue,
            'days_delta' => $daysDelta,
            'prefix' => $prefix,
            'subject' => (string) ($checkin['full_name'] ?? 'Contact'),
            'detail' => $detailParts !== [] ? implode(' · ', $detailParts) : null,
            'date' => $date,
            'time_label' => $this->formatTimeLabel($daysDelta, $date),
            'icon' => 'bi-arrow-repeat',
            'icon_bg' => $isOverdue ? 'bg-danger text-white' : 'bg-success text-white',
            'url' => $isOverdue ? '/reconnect?status=overdue' : '/reconnect?status=upcoming',
            'contact_id' => $checkin['contact_id'] ?? null,
        ];
    }

    private function formatTimeLabel(int $daysDelta, string $date, ?string $time = null): string
    {
        $shortDate = $date !== '' ? Carbon::parse($date)->format('M j') : '';

        if ($daysDelta < 0) {
            $base = abs($daysDelta).'d overdue';
        } elseif ($daysDelta === 0) {
            $base = $time !== null ? 'Today at '.$time : 'Today';
        } elseif ($daysDelta === 1) {
            $base = $time !== null ? 'Tomorrow at '.$time : 'Tomorrow';
        } else {
            $base = $time !== null ? "In {$daysDelta} days at {$time}" : "In {$daysDelta} days";
        }

        return $shortDate !== '' ? "{$base} · {$shortDate}" : $base;
    }
}
