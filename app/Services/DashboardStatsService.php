<?php

namespace App\Services;

use App\Models\Circle;
use App\Models\Contact;
use App\Models\ContactAddress;
use App\Models\Interaction;
use App\Models\Relationship;
use App\Models\Reminder;
use Illuminate\Support\Carbon;

class DashboardStatsService
{
    /**
     * Interaction types counted as active check-ins in the Relationship Activity chart.
     *
     * @var list<string>
     */
    private const CHECKIN_INTERACTION_TYPES = [
        'Call',
        'Meeting',
        'WhatsApp / Message',
        'Email',
    ];

    /**
     * Canonical category presentation metadata for the Network Breakdown donut chart.
     *
     * @var array<string, array{color: string, legend_class: string}>
     */
    private const DONUT_CATEGORY_META = [
        'Professional' => ['color' => '#B4F105', 'legend_class' => 'bg-lime-accent'],
        'Family' => ['color' => '#051C12', 'legend_class' => 'bg-forest-medium'],
        'Social' => ['color' => '#F97316', 'legend_class' => 'bg-brand-orange'],
        'Custom' => ['color' => '#6C7E75', 'legend_class' => ''],
    ];

    /**
     * Resolve start/end date boundaries for dashboard queries.
     *
     * @return array{
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     default_dates: list<string>,
     *     label: string,
     *     is_custom: bool
     * }
     */
    public function resolveDateRange(?string $startDate = null, ?string $endDate = null): array
    {
        $today = Carbon::today();
        $cleanStart = $startDate !== null ? trim($startDate) : '';
        $cleanEnd = $endDate !== null ? trim($endDate) : '';
        $isCustom = $cleanStart !== '' || $cleanEnd !== '';

        if ($cleanStart === '' && $cleanEnd === '') {
            $end = $today->copy();
            $start = $today->copy()->subDays(30);
        } elseif ($cleanStart !== '' && $cleanEnd === '') {
            $start = Carbon::createFromFormat('Y-m-d', $cleanStart)->startOfDay();
            $end = $today->gte($start) ? $today->copy() : $start->copy();
        } elseif ($cleanStart === '' && $cleanEnd !== '') {
            $end = Carbon::createFromFormat('Y-m-d', $cleanEnd)->startOfDay();
            $start = $end->copy()->subDays(30);
        } else {
            $start = Carbon::createFromFormat('Y-m-d', $cleanStart)->startOfDay();
            $end = Carbon::createFromFormat('Y-m-d', $cleanEnd)->startOfDay();
        }

        return [
            'start' => $start,
            'end' => $end,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'default_dates' => [$start->toDateString(), $end->toDateString()],
            'label' => $start->isSameDay($end)
                ? $start->format('F j, Y')
                : $start->format('F j, Y').' - '.$end->format('F j, Y'),
            'is_custom' => $isCustom,
        ];
    }

    /**
     * Format resolved date range metadata for JSON responses.
     *
     * @param  array{
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     default_dates: list<string>,
     *     label: string,
     *     is_custom: bool
     * }  $range
     * @return array{start_date: string, end_date: string, default_dates: list<string>, label: string, is_custom: bool}
     */
    public function formatDateRangeForApi(array $range): array
    {
        return [
            'start_date' => $range['start_date'],
            'end_date' => $range['end_date'],
            'default_dates' => $range['default_dates'],
            'label' => $range['label'],
            'is_custom' => $range['is_custom'],
        ];
    }

    /**
     * Build the full aggregated payload for the homepage dashboard.
     *
     * @return array<string, mixed>
     */
    public function buildAll(
        ?string $startDate = null,
        ?string $endDate = null,
        int $upcomingLimit = 5,
        int $circlesLimit = 5
    ): array {
        $range = $this->resolveDateRange($startDate, $endDate);
        $today = Carbon::today();

        return [
            'date_range' => $this->formatDateRangeForApi($range),
            'highlight' => $this->buildHighlight($today, $range),
            'contacts_stat' => $this->buildContactsStat($range),
            'reconnect_stat' => $this->buildReconnectStat($range),
            'activity_chart' => $this->buildActivityChart($range),
            'upcoming_items' => $this->buildUpcomingItems($upcomingLimit, $today, $range),
            'circles_overview' => $this->buildCirclesOverview($circlesLimit, $today, $range),
            'network_donut' => $this->buildNetworkDonut($range),
        ];
    }

    /**
     * Build the green milestone highlight card metrics.
     *
     * @param  array{
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     default_dates: list<string>,
     *     label: string,
     *     is_custom: bool
     * }|null  $range
     * @return array<string, mixed>
     */
    public function buildHighlight(?Carbon $today = null, ?array $range = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();

        $typeRank = static fn (string $type): int => match ($type) {
            'birthday' => 0,
            'anniversary' => 1,
            default => 2,
        };

        if ($range !== null && $range['is_custom']) {
            $rangeMilestones = $this->collectMilestonesInRange($range['start'], $range['end'], $today);
            usort($rangeMilestones, static function (array $a, array $b) use ($typeRank): int {
                $dateCmp = strcmp((string) $a['date'], (string) $b['date']);
                if ($dateCmp !== 0) {
                    return $dateCmp;
                }

                $rankCompare = $typeRank($a['type']) <=> $typeRank($b['type']);
                if ($rankCompare !== 0) {
                    return $rankCompare;
                }

                return strcasecmp((string) $a['contact_name'], (string) $b['contact_name']);
            });

            $overdueCount = count($this->collectCadenceStatuses($range['end'])['overdue']);
            $todayInRangeCount = count(array_filter(
                $rangeMilestones,
                static fn (array $item): bool => $item['days_delta'] === 0
            ));

            if ($rangeMilestones !== []) {
                $primary = $rangeMilestones[0];
                $moreInRange = max(0, count($rangeMilestones) - 1);
                $primaryDateLabel = Carbon::parse($primary['date'])->format('M j');
                $baseText = "{$primary['title']} on {$primaryDateLabel}";
                $text = $moreInRange > 0
                    ? $baseText." — {$moreInRange} more in range"
                    : $baseText;

                return [
                    'badge' => 'Selected Range',
                    'date' => $range['label'],
                    'text' => $text,
                    'cta_label' => 'View Reminders',
                    'route' => 'reminders.index',
                    'url' => route('reminders.index', [], false),
                    'today_count' => $todayInRangeCount,
                    'week_count' => count($rangeMilestones),
                    'overdue_count' => $overdueCount,
                    'featured_item' => $this->formatFeaturedItem($primary),
                ];
            }

            if ($overdueCount > 0) {
                $subject = $overdueCount === 1 ? 'contact is' : 'contacts are';

                return [
                    'badge' => 'Check-Ins',
                    'date' => $range['label'],
                    'text' => "{$overdueCount} {$subject} overdue for a check-in as of ".$range['end']->format('M j, Y').' — reach out to stay close.',
                    'cta_label' => 'Reconnect Queue',
                    'route' => 'reconnect.index',
                    'url' => route('reconnect.index', [], false),
                    'today_count' => 0,
                    'week_count' => 0,
                    'overdue_count' => $overdueCount,
                    'featured_item' => null,
                ];
            }

            return [
                'badge' => 'Selected Range',
                'date' => $range['label'],
                'text' => 'No milestones or overdue check-ins in the selected date range.',
                'cta_label' => 'View Reminders',
                'route' => 'reminders.index',
                'url' => route('reminders.index', [], false),
                'today_count' => 0,
                'week_count' => 0,
                'overdue_count' => 0,
                'featured_item' => null,
            ];
        }

        $milestones = $this->collectMilestones($today, 30);
        $overdueCount = count($this->collectCadenceStatuses($today)['overdue']);

        $sortMilestones = static function (array $a, array $b) use ($typeRank): int {
            if ($a['days_delta'] !== $b['days_delta']) {
                return $a['days_delta'] <=> $b['days_delta'];
            }

            $rankCompare = $typeRank($a['type']) <=> $typeRank($b['type']);
            if ($rankCompare !== 0) {
                return $rankCompare;
            }

            return strcasecmp((string) $a['contact_name'], (string) $b['contact_name']);
        };

        $todayMilestones = array_values(array_filter(
            $milestones,
            static fn (array $item): bool => $item['days_delta'] === 0
        ));
        usort($todayMilestones, $sortMilestones);

        $weekMilestones = array_values(array_filter(
            $milestones,
            static fn (array $item): bool => $item['days_delta'] >= 0 && $item['days_delta'] <= 7
        ));
        usort($weekMilestones, $sortMilestones);

        $upcomingMilestones = array_values(array_filter(
            $milestones,
            static fn (array $item): bool => $item['days_delta'] >= 0
        ));
        usort($upcomingMilestones, $sortMilestones);

        $todayCount = count($todayMilestones);
        $weekCount = count($weekMilestones);

        if ($todayMilestones !== []) {
            $primary = $todayMilestones[0];
            $moreThisWeek = max(0, $weekCount - 1);
            $name = $primary['contact_name'];

            if ($primary['type'] === 'birthday') {
                $age = $primary['age'] ?? null;
                $baseText = ($age !== null && $age > 0 && $age <= 150)
                    ? "{$name} turns {$age} today"
                    : "{$name} celebrates a birthday today";
            } elseif ($primary['type'] === 'anniversary') {
                $years = $primary['years'] ?? null;
                $baseText = ($years !== null && $years > 0 && $years <= 150)
                    ? "{$name} celebrates their ".$this->ordinal($years).' anniversary today'
                    : "{$name} celebrates an anniversary today";
            } elseif ($primary['type'] === 'reminder') {
                $baseText = "{$name} — {$primary['task']} today";
            } else {
                $baseText = "Follow-up today with {$name}: {$primary['task']}";
            }

            $text = $moreThisWeek > 0
                ? $baseText." — {$moreThisWeek} more ".($moreThisWeek === 1 ? 'milestone' : 'milestones').' this week'
                : $baseText;

            return [
                'badge' => 'Today',
                'date' => $today->format('M jS Y'),
                'text' => $text,
                'cta_label' => 'View Reminders',
                'route' => 'reminders.index',
                'url' => route('reminders.index', [], false),
                'today_count' => $todayCount,
                'week_count' => $weekCount,
                'overdue_count' => $overdueCount,
                'featured_item' => $this->formatFeaturedItem($primary),
            ];
        }

        if ($upcomingMilestones !== []) {
            $primary = $upcomingMilestones[0];
            $moreUpcoming = max(0, count($upcomingMilestones) - 1);
            $timingPhrase = $primary['days_delta'] === 1 ? 'tomorrow' : "in {$primary['days_delta']} days";
            $baseText = "{$primary['title']} {$timingPhrase}";
            $text = $moreUpcoming > 0
                ? $baseText." — {$moreUpcoming} more upcoming"
                : $baseText;

            return [
                'badge' => $primary['days_delta'] <= 7 ? 'This Week' : 'Upcoming',
                'date' => Carbon::parse($primary['date'])->format('M jS Y'),
                'text' => $text,
                'cta_label' => 'View Reminders',
                'route' => 'reminders.index',
                'url' => route('reminders.index', [], false),
                'today_count' => 0,
                'week_count' => $weekCount,
                'overdue_count' => $overdueCount,
                'featured_item' => $this->formatFeaturedItem($primary),
            ];
        }

        if ($overdueCount > 0) {
            $subject = $overdueCount === 1 ? 'contact is' : 'contacts are';

            return [
                'badge' => 'Check-Ins',
                'date' => $today->format('M jS Y'),
                'text' => "{$overdueCount} {$subject} overdue for a check-in — reach out to stay close.",
                'cta_label' => 'Reconnect Queue',
                'route' => 'reconnect.index',
                'url' => route('reconnect.index', [], false),
                'today_count' => 0,
                'week_count' => 0,
                'overdue_count' => $overdueCount,
                'featured_item' => null,
            ];
        }

        return [
            'badge' => 'Today',
            'date' => $today->format('M jS Y'),
            'text' => 'No milestones due today — add birthdays, anniversaries, or follow-ups to stay ahead.',
            'cta_label' => 'View Reminders',
            'route' => 'reminders.index',
            'url' => route('reminders.index', [], false),
            'today_count' => 0,
            'week_count' => 0,
            'overdue_count' => 0,
            'featured_item' => null,
        ];
    }

    /**
     * Build the Total Contacts stat card and 12-point sparkline.
     *
     * @param  array{
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     default_dates: list<string>,
     *     label: string,
     *     is_custom: bool
     * }  $range
     * @return array<string, mixed>
     */
    public function buildContactsStat(array $range): array
    {
        $rangeStartTs = $range['start']->copy()->startOfDay();
        $rangeEndTs = $range['end']->copy()->endOfDay();

        $createdTimestamps = Contact::query()
            ->where('created_at', '<=', $rangeEndTs)
            ->pluck('created_at')
            ->filter()
            ->map(static fn ($ts): Carbon => $ts instanceof Carbon ? $ts : Carbon::parse((string) $ts));

        $totalAllTime = Contact::query()->count();
        $value = $createdTimestamps->count();

        $addedInRange = $createdTimestamps->filter(
            static fn (Carbon $ts): bool => $ts->gte($rangeStartTs) && $ts->lte($rangeEndTs)
        )->count();

        $checkpoints = $this->buildCheckpoints($range['start'], $range['end'], 12);
        $sparkline = [];
        $sparklineLabels = [];

        foreach ($checkpoints as $checkpoint) {
            $checkpointEnd = $checkpoint->copy()->endOfDay();
            $sparkline[] = $createdTimestamps->filter(
                static fn (Carbon $ts): bool => $ts->lte($checkpointEnd)
            )->count();
            $sparklineLabels[] = $checkpoint->format('M j');
        }

        $periodWord = $range['is_custom'] ? 'in range' : 'this month';
        $trend = $addedInRange > 0
            ? "+{$addedInRange} added {$periodWord}"
            : "No new contacts {$periodWord}";

        return [
            'label' => 'Total Contacts',
            'value' => $value,
            'total_all_time' => $totalAllTime,
            'added_in_range' => $addedInRange,
            'trend' => $trend,
            'trend_direction' => 'up',
            'unit' => 'contacts',
            'sparkline' => $sparkline,
            'sparkline_labels' => $sparklineLabels,
        ];
    }

    /**
     * Build the Reconnect Due stat card and 12-point sparkline.
     *
     * @param  array{
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     default_dates: list<string>,
     *     label: string,
     *     is_custom: bool
     * }  $range
     * @return array<string, mixed>
     */
    public function buildReconnectStat(array $range): array
    {
        $referenceDate = $range['end']->copy()->startOfDay();
        $statuses = $this->collectCadenceStatuses($referenceDate);

        $overdueCount = count($statuses['overdue']);
        $dueThisWeekCount = count($statuses['due_this_week']);
        $upcoming7dCount = count($statuses['upcoming_7d']);
        $value = $overdueCount + $dueThisWeekCount;
        $badgeVariant = $overdueCount > 0 ? 'overdue' : ($upcoming7dCount > 0 ? 'upcoming' : 'none');
        $badgeCount = $overdueCount > 0 ? $overdueCount : $upcoming7dCount;

        $checkpoints = $this->buildCheckpoints($range['start'], $range['end'], 12);
        $sparklineLabels = array_map(
            static fn (Carbon $cp): string => $cp->format('M j'),
            $checkpoints
        );

        $cadenceContacts = Contact::query()
            ->with(['circles'])
            ->where('cadence_enabled', true)
            ->where(function ($query) use ($referenceDate): void {
                $query->whereNull('created_at')
                    ->orWhere('created_at', '<=', $referenceDate->copy()->endOfDay());
            })
            ->get();

        $contactIds = $cadenceContacts->pluck('id')->all();
        $interactionsByContact = $contactIds === []
            ? collect()
            : Interaction::query()
                ->select(['contact_id', 'occurred_at'])
                ->whereIn('contact_id', $contactIds)
                ->orderByDesc('occurred_at')
                ->get()
                ->groupBy('contact_id');

        $sparkline = [];
        $lastIndex = count($checkpoints) - 1;

        foreach ($checkpoints as $index => $checkpoint) {
            if ($index === $lastIndex) {
                $sparkline[] = $value;

                continue;
            }

            $d = $checkpoint->copy()->startOfDay();
            $dEnd = $d->copy()->endOfDay();
            $dueCount = 0;

            foreach ($cadenceContacts as $contact) {
                if ($contact->created_at !== null && $contact->created_at->gt($dEnd)) {
                    continue;
                }

                $effectiveDays = $contact->effectiveCadenceDays();
                $contactLimitDate = $d->copy()->addDays($contact->dueSoonWindowDays());
                $contactInteractions = $interactionsByContact->get($contact->id, collect());

                /** @var Interaction|null $latestBeforeOrOn */
                $latestBeforeOrOn = $contactInteractions->first(
                    static fn (Interaction $it): bool => $it->occurred_at !== null && $it->occurred_at->lte($dEnd)
                );

                $hasInteractionAfter = $contactInteractions->contains(
                    static fn (Interaction $it): bool => $it->occurred_at !== null && $it->occurred_at->gt($dEnd)
                );

                $dueAt = null;
                if ($latestBeforeOrOn !== null && $effectiveDays !== null && $effectiveDays > 0) {
                    $dueAt = $latestBeforeOrOn->occurred_at->copy()->startOfDay()->addDays($effectiveDays);
                } elseif ($contact->next_checkin_date !== null && ! $hasInteractionAfter) {
                    $dueAt = $contact->next_checkin_date->copy()->startOfDay();
                } elseif ($effectiveDays !== null && $effectiveDays > 0 && $contact->created_at !== null) {
                    $dueAt = $contact->created_at->copy()->startOfDay()->addDays($effectiveDays);
                }

                if ($dueAt !== null && $dueAt->lte($contactLimitDate)) {
                    $dueCount++;
                }
            }

            $sparkline[] = $dueCount;
        }

        if ($value === 0) {
            $trend = 'All caught up';
            $trendDirection = 'up';
        } else {
            $trend = "{$overdueCount} overdue · {$dueThisWeekCount} due this week";
            $trendDirection = 'down';
        }

        return [
            'label' => 'Reconnect Due',
            'value' => $value,
            'overdue_count' => $overdueCount,
            'due_this_week_count' => $dueThisWeekCount,
            'upcoming_7d_count' => $upcoming7dCount,
            'badge_count' => $badgeCount,
            'badge_variant' => $badgeVariant,
            'trend' => $trend,
            'trend_direction' => $trendDirection,
            'unit' => 'due',
            'sparkline' => $sparkline,
            'sparkline_labels' => $sparklineLabels,
        ];
    }

    /**
     * Build the Relationship Activity grouped bar chart metrics.
     *
     * @param  array{
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     default_dates: list<string>,
     *     label: string,
     *     is_custom: bool
     * }  $range
     * @return array<string, mixed>
     */
    public function buildActivityChart(array $range): array
    {
        $buckets = [];
        $granularity = 'monthly';
        $spanDays = $this->diffCalendarDays($range['start'], $range['end']) + 1;

        if (! $range['is_custom']) {
            $endMonth = $range['end']->copy()->startOfMonth();
            for ($m = 7; $m >= 0; $m--) {
                $bStart = $endMonth->copy()->subMonths($m)->startOfDay();
                $bEnd = $bStart->copy()->endOfMonth()->endOfDay();
                $buckets[] = [
                    'start' => $bStart,
                    'end' => $bEnd,
                    'label' => $bStart->format('M'),
                ];
            }
            $windowStart = $buckets[0]['start'];
            $windowEnd = $buckets[count($buckets) - 1]['end'];
        } else {
            $windowStart = $range['start']->copy()->startOfDay();
            $windowEnd = $range['end']->copy()->endOfDay();

            if ($spanDays <= 14) {
                $granularity = 'daily';
                $cursor = $range['start']->copy()->startOfDay();
                while ($cursor->lte($range['end'])) {
                    $buckets[] = [
                        'start' => $cursor->copy()->startOfDay(),
                        'end' => $cursor->copy()->endOfDay(),
                        'label' => $cursor->format('M j'),
                    ];
                    $cursor->addDay();
                }
            } elseif ($spanDays <= 62) {
                $granularity = 'weekly';
                $cursor = $range['start']->copy()->startOfDay();
                while ($cursor->lte($range['end'])) {
                    $bStart = $cursor->copy()->startOfDay();
                    $bEnd = $cursor->copy()->addDays(6)->endOfDay();
                    if ($bEnd->gt($windowEnd)) {
                        $bEnd = $windowEnd->copy();
                    }
                    $buckets[] = [
                        'start' => $bStart,
                        'end' => $bEnd,
                        'label' => $bStart->format('M j'),
                    ];
                    $cursor->addDays(7);
                }
            } else {
                $granularity = 'monthly';
                $monthCursor = $range['start']->copy()->startOfMonth();
                $lastMonth = $range['end']->copy()->startOfMonth();
                $monthStarts = [];
                while ($monthCursor->lte($lastMonth)) {
                    $monthStarts[] = $monthCursor->copy();
                    $monthCursor->addMonth();
                }

                $monthNames = array_map(static fn (Carbon $dt): string => $dt->format('M'), $monthStarts);
                $includeYear = count($monthStarts) > 12 || count(array_unique($monthNames)) !== count($monthNames);

                foreach ($monthStarts as $idx => $monthStart) {
                    $bStart = $idx === 0 ? $windowStart->copy() : $monthStart->copy()->startOfDay();
                    $bEnd = $idx === count($monthStarts) - 1 ? $windowEnd->copy() : $monthStart->copy()->endOfMonth()->endOfDay();
                    $buckets[] = [
                        'start' => $bStart,
                        'end' => $bEnd,
                        'label' => $includeYear ? $monthStart->format("M 'y") : $monthStart->format('M'),
                    ];
                }
            }
        }

        $bucketCount = count($buckets);
        $seriesA = array_fill(0, $bucketCount, 0);
        $checkinsPerBucket = array_fill(0, $bucketCount, 0);
        $linksPerBucket = array_fill(0, $bucketCount, 0);

        $interactions = Interaction::query()
            ->select(['type', 'occurred_at'])
            ->whereBetween('occurred_at', [$windowStart, $windowEnd])
            ->get();

        foreach ($interactions as $interaction) {
            if ($interaction->occurred_at === null) {
                continue;
            }
            foreach ($buckets as $idx => $bucket) {
                if ($interaction->occurred_at->gte($bucket['start']) && $interaction->occurred_at->lte($bucket['end'])) {
                    $seriesA[$idx]++;
                    if (in_array($interaction->type, self::CHECKIN_INTERACTION_TYPES, true)) {
                        $checkinsPerBucket[$idx]++;
                    }
                    break;
                }
            }
        }

        $relationshipDates = Relationship::query()
            ->whereBetween('created_at', [$windowStart, $windowEnd])
            ->pluck('created_at');

        foreach ($relationshipDates as $createdAt) {
            if ($createdAt === null) {
                continue;
            }
            $ts = $createdAt instanceof Carbon ? $createdAt : Carbon::parse((string) $createdAt);
            foreach ($buckets as $idx => $bucket) {
                if ($ts->gte($bucket['start']) && $ts->lte($bucket['end'])) {
                    $linksPerBucket[$idx]++;
                    break;
                }
            }
        }

        $seriesB = [];
        for ($i = 0; $i < $bucketCount; $i++) {
            $seriesB[] = $checkinsPerBucket[$i] + $linksPerBucket[$i];
        }

        $totalInteractions = array_sum($seriesA);
        $checkinsTotal = array_sum($checkinsPerBucket);
        $linksTotal = array_sum($linksPerBucket);
        $totalSeriesB = $checkinsTotal + $linksTotal;

        $headline = $totalInteractions === 1
            ? '1 Interaction'
            : number_format($totalInteractions).' Interactions';

        if (! $range['is_custom']) {
            $current = $seriesA[$bucketCount - 1] ?? 0;
            $previous = $seriesA[$bucketCount - 2] ?? 0;

            if ($previous > 0) {
                $changePercent = (int) round((($current - $previous) / $previous) * 100);
                $sign = $changePercent > 0 ? '+' : '';
                $trend = "{$sign}{$changePercent}% from last month";
                $trendDirection = $changePercent >= 0 ? 'up' : 'down';
            } elseif ($current > 0) {
                $changePercent = 100;
                $trend = "+{$current} this month";
                $trendDirection = 'up';
            } else {
                $changePercent = 0;
                $trend = 'No recent activity';
                $trendDirection = 'up';
            }
        } else {
            $prevEnd = $range['start']->copy()->subDay()->endOfDay();
            $prevStart = $range['start']->copy()->subDays($spanDays)->startOfDay();
            $previous = Interaction::query()
                ->whereBetween('occurred_at', [$prevStart, $prevEnd])
                ->count();

            if ($previous > 0) {
                $changePercent = (int) round((($totalInteractions - $previous) / $previous) * 100);
                $sign = $changePercent > 0 ? '+' : '';
                $trend = "{$sign}{$changePercent}% from previous period";
                $trendDirection = $changePercent >= 0 ? 'up' : 'down';
            } elseif ($totalInteractions > 0) {
                $changePercent = 100;
                $trend = "+{$totalInteractions} in selected range";
                $trendDirection = 'up';
            } else {
                $changePercent = 0;
                $trend = 'No activity in selected range';
                $trendDirection = 'up';
            }
        }

        return [
            'title' => 'Relationship Activity',
            'headline' => $headline,
            'total_interactions' => $totalInteractions,
            'total_checkins_and_links' => $totalSeriesB,
            'checkins_total' => $checkinsTotal,
            'links_total' => $linksTotal,
            'change_percent' => $changePercent,
            'trend' => $trend,
            'trend_direction' => $trendDirection,
            'granularity' => $granularity,
            'categories' => array_map(static fn (array $b): string => $b['label'], $buckets),
            'series_a_name' => 'Interactions',
            'series_a' => $seriesA,
            'series_b_name' => 'Check-Ins & Links',
            'series_b' => $seriesB,
        ];
    }

    /**
     * Build the Upcoming & Due feed combining milestones, follow-ups, and cadence check-ins.
     *
     * @param  array{
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     default_dates: list<string>,
     *     label: string,
     *     is_custom: bool
     * }|null  $range
     * @return list<array<string, mixed>>
     */
    public function buildUpcomingItems(int $limit = 5, ?Carbon $today = null, ?array $range = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $limit = max(1, min(20, $limit));

        if ($range !== null && $range['is_custom']) {
            $startDay = $range['start']->copy()->startOfDay();
            $endDay = $range['end']->copy()->startOfDay();
            $endTs = $endDay->copy()->endOfDay();

            $items = $this->collectMilestonesInRange($startDay, $endDay, $today);

            $cadenceContacts = Contact::query()
                ->with(['circles', 'addresses'])
                ->where('cadence_enabled', true)
                ->where(static function ($query) use ($endTs): void {
                    $query->whereNull('created_at')
                        ->orWhere('created_at', '<=', $endTs);
                })
                ->get();

            foreach ($cadenceContacts as $contact) {
                $dueDate = $this->resolveEffectiveDueDate($contact);
                if ($dueDate === null || $dueDate->lt($startDay) || $dueDate->gt($endDay)) {
                    continue;
                }

                $daysDelta = $this->diffCalendarDays($today, $dueDate);
                $primaryCircle = $contact->circles->first()?->name;
                $cadenceDays = $contact->effectiveCadenceDays();
                $city = $this->extractCity($contact->addresses->first());
                $subtitleParts = array_filter([
                    $primaryCircle,
                    $cadenceDays ? "{$cadenceDays}-day cadence" : null,
                    $city,
                ]);

                if ($daysDelta < 0) {
                    $badge = abs($daysDelta).'d overdue';
                    $badgeClass = 'text-danger';
                } elseif ($daysDelta === 0) {
                    $badge = 'Due today';
                    $badgeClass = 'text-warning';
                } else {
                    $badge = "Due in {$daysDelta}d";
                    $badgeClass = 'text-warning';
                }

                $items[] = [
                    'type' => 'checkin',
                    'contact_id' => $contact->id,
                    'contact_name' => $contact->full_name,
                    'title' => $daysDelta < 0
                        ? "{$contact->full_name} — Overdue Check-In"
                        : "{$contact->full_name} — Cadence Check-In",
                    'subtitle' => implode(' · ', $subtitleParts),
                    'badge' => $badge,
                    'badge_class' => $badgeClass,
                    'icon' => 'bi-arrow-repeat',
                    'date' => $dueDate->toDateString(),
                    'days_delta' => $daysDelta,
                    'route' => null,
                    'url' => null,
                    'modal' => '#checkinModal',
                    'modal_fields' => [
                        'contact_id' => $contact->id,
                        'mode' => 'checkin',
                    ],
                ];
            }

            usort($items, static function (array $a, array $b): int {
                $dateCmp = strcmp((string) $a['date'], (string) $b['date']);
                if ($dateCmp !== 0) {
                    return $dateCmp;
                }

                return strcasecmp((string) $a['title'], (string) $b['title']);
            });

            $sliced = array_slice($items, 0, $limit);

            return array_map(static fn (array $item): array => [
                'type' => $item['type'],
                'contact_id' => $item['contact_id'],
                'title' => $item['title'],
                'subtitle' => $item['subtitle'],
                'badge' => $item['badge'],
                'badge_class' => $item['badge_class'],
                'icon' => $item['icon'],
                'date' => $item['date'],
                'days_delta' => $item['days_delta'],
                'route' => $item['route'],
                'url' => $item['url'],
                'modal' => $item['modal'],
                'modal_fields' => $item['modal_fields'],
            ], $sliced);
        }

        $items = $this->collectMilestones($today, 30);
        $statuses = $this->collectCadenceStatuses($today);

        foreach ($statuses['overdue'] as $entry) {
            /** @var Contact $contact */
            $contact = $entry['contact'];
            $daysDelta = $entry['days_delta'];
            $subtitleParts = array_filter([
                $entry['primary_circle'],
                $entry['cadence_days'] ? "{$entry['cadence_days']}-day cadence" : null,
                $entry['city'],
            ]);

            $items[] = [
                'type' => 'checkin',
                'contact_id' => $contact->id,
                'contact_name' => $contact->full_name,
                'title' => "{$contact->full_name} — Overdue Check-In",
                'subtitle' => implode(' · ', $subtitleParts),
                'badge' => abs($daysDelta).'d overdue',
                'badge_class' => 'text-danger',
                'icon' => 'bi-arrow-repeat',
                'date' => $entry['due_date']->toDateString(),
                'days_delta' => $daysDelta,
                'route' => null,
                'url' => null,
                'modal' => '#checkinModal',
                'modal_fields' => [
                    'contact_id' => $contact->id,
                    'mode' => 'checkin',
                ],
            ];
        }

        foreach ($statuses['due_this_week'] as $entry) {
            /** @var Contact $contact */
            $contact = $entry['contact'];
            $daysDelta = $entry['days_delta'];
            $subtitleParts = array_filter([
                $entry['primary_circle'],
                $entry['cadence_days'] ? "{$entry['cadence_days']}-day cadence" : null,
                $entry['city'],
            ]);

            $items[] = [
                'type' => 'checkin',
                'contact_id' => $contact->id,
                'contact_name' => $contact->full_name,
                'title' => "{$contact->full_name} — Cadence Check-In",
                'subtitle' => implode(' · ', $subtitleParts),
                'badge' => $daysDelta === 0 ? 'Due today' : "Due in {$daysDelta}d",
                'badge_class' => 'text-warning',
                'icon' => 'bi-arrow-repeat',
                'date' => $entry['due_date']->toDateString(),
                'days_delta' => $daysDelta,
                'route' => null,
                'url' => null,
                'modal' => '#checkinModal',
                'modal_fields' => [
                    'contact_id' => $contact->id,
                    'mode' => 'checkin',
                ],
            ];
        }

        $urgencyGroup = static function (array $item): int {
            if ($item['days_delta'] === 0 && $item['type'] !== 'checkin') {
                return 0;
            }
            if ($item['days_delta'] < 0) {
                return 1;
            }
            if ($item['days_delta'] === 0 && $item['type'] === 'checkin') {
                return 2;
            }

            return 3;
        };

        usort($items, static function (array $a, array $b) use ($urgencyGroup): int {
            $groupA = $urgencyGroup($a);
            $groupB = $urgencyGroup($b);
            if ($groupA !== $groupB) {
                return $groupA <=> $groupB;
            }

            if ($a['days_delta'] !== $b['days_delta']) {
                return $a['days_delta'] <=> $b['days_delta'];
            }

            return strcasecmp((string) $a['title'], (string) $b['title']);
        });

        $sliced = array_slice($items, 0, $limit);

        return array_map(static fn (array $item): array => [
            'type' => $item['type'],
            'contact_id' => $item['contact_id'],
            'title' => $item['title'],
            'subtitle' => $item['subtitle'],
            'badge' => $item['badge'],
            'badge_class' => $item['badge_class'],
            'icon' => $item['icon'],
            'date' => $item['date'],
            'days_delta' => $item['days_delta'],
            'route' => $item['route'],
            'url' => $item['url'],
            'modal' => $item['modal'],
            'modal_fields' => $item['modal_fields'],
        ], $sliced);
    }

    /**
     * Build the Circles Overview progress bar rows.
     *
     * @param  array{
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     default_dates: list<string>,
     *     label: string,
     *     is_custom: bool
     * }|null  $range
     * @return list<array<string, mixed>>
     */
    public function buildCirclesOverview(int $circlesLimit = 5, ?Carbon $today = null, ?array $range = null): array
    {
        return $this->buildCirclesOverviewResponse($circlesLimit, $today, $range)['circles_overview'];
    }

    /**
     * Build the full Circles Overview API payload including totals.
     *
     * @param  array{
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     default_dates: list<string>,
     *     label: string,
     *     is_custom: bool
     * }|null  $range
     * @return array<string, mixed>
     */
    public function buildCirclesOverviewResponse(int $circlesLimit = 5, ?Carbon $today = null, ?array $range = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $circlesLimit = max(1, min(20, $circlesLimit));
        $isCustom = $range !== null && $range['is_custom'];

        if ($isCustom) {
            $rangeStartTs = $range['start']->copy()->startOfDay();
            $rangeEndTs = $range['end']->copy()->endOfDay();

            $circles = Circle::query()
                ->withCount(['contacts' => static function ($query) use ($rangeStartTs, $rangeEndTs): void {
                    $query->whereBetween('contacts.created_at', [$rangeStartTs, $rangeEndTs]);
                }])
                ->orderByDesc('contacts_count')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            $totalContacts = Contact::query()
                ->whereBetween('created_at', [$rangeStartTs, $rangeEndTs])
                ->count();
            $overdueCount = count($this->collectCadenceStatuses($range['end'])['overdue']);
        } else {
            $circles = Circle::query()
                ->withCount('contacts')
                ->orderByDesc('contacts_count')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            $totalContacts = Contact::query()->count();
            $overdueCount = count($this->collectCadenceStatuses($today)['overdue']);
        }

        $topCircles = $circles->take($circlesLimit)->values();

        $maxCount = max(
            1,
            (int) ($topCircles->max('contacts_count') ?? 0),
            $overdueCount
        );

        $bars = [];
        foreach ($topCircles as $idx => $circle) {
            $count = (int) $circle->contacts_count;
            $percent = $count === 0 ? 0 : min(100, max(4, (int) round(($count / $maxCount) * 100)));
            $sharePercent = $totalContacts > 0 ? (int) round(($count / $totalContacts) * 100) : 0;

            $bars[] = [
                'type' => 'circle',
                'circle_id' => $circle->id,
                'label' => $circle->name,
                'value' => (string) $count,
                'count' => $count,
                'percent' => $percent,
                'share_percent' => $sharePercent,
                'bar_class' => $idx < 3 ? 'bg-lime-accent' : 'bg-lime-accent opacity-50',
                'color' => $circle->color ?: '#072F1F',
            ];
        }

        $bars[] = [
            'type' => 'overdue_checkins',
            'circle_id' => null,
            'label' => 'Overdue Check-Ins',
            'value' => (string) $overdueCount,
            'count' => $overdueCount,
            'percent' => $overdueCount === 0 ? 0 : min(100, max(4, (int) round(($overdueCount / $maxCount) * 100))),
            'share_percent' => $totalContacts > 0 ? (int) round(($overdueCount / $totalContacts) * 100) : 0,
            'bar_class' => 'bg-brand-orange',
            'color' => '#F97316',
        ];

        return [
            'circles_overview' => $bars,
            'total_circles' => $circles->count(),
            'total_contacts' => $totalContacts,
            'overdue_checkins' => $overdueCount,
        ];
    }

    /**
     * Build the Network Breakdown donut chart metrics from saved relationships.
     *
     * @param  array{
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     default_dates: list<string>,
     *     label: string,
     *     is_custom: bool
     * }|null  $range
     * @return array<string, mixed>
     */
    public function buildNetworkDonut(?array $range = null): array
    {
        $isCustom = $range !== null && $range['is_custom'];
        $query = Relationship::query();
        if ($isCustom) {
            $query->whereBetween('created_at', [
                $range['start']->copy()->startOfDay(),
                $range['end']->copy()->endOfDay(),
            ]);
        }

        $rows = $query
            ->selectRaw('category, COUNT(*) as aggregate_count')
            ->groupBy('category')
            ->get();

        $tallies = [
            'Professional' => 0,
            'Family' => 0,
            'Social' => 0,
            'Custom' => 0,
        ];

        foreach ($rows as $row) {
            $category = (string) ($row->category ?? '');
            $count = (int) ($row->aggregate_count ?? 0);
            if (array_key_exists($category, $tallies)) {
                $tallies[$category] += $count;
            } else {
                $tallies['Custom'] += $count;
            }
        }

        $labels = ['Professional', 'Family', 'Social'];
        if ($tallies['Custom'] > 0) {
            $labels[] = 'Custom';
        }

        $counts = array_map(static fn (string $label): int => $tallies[$label], $labels);
        $colors = array_map(static fn (string $label): string => self::DONUT_CATEGORY_META[$label]['color'], $labels);
        $legendClasses = array_map(static fn (string $label): string => self::DONUT_CATEGORY_META[$label]['legend_class'], $labels);

        $totalCount = array_sum($counts);
        $series = $this->calculateRoundedPercentages($counts, $totalCount);

        $categoriesList = [];
        foreach ($labels as $idx => $label) {
            $categoriesList[] = [
                'label' => $label,
                'count' => $counts[$idx],
                'percentage' => $series[$idx],
                'color' => $colors[$idx],
                'legend_class' => $legendClasses[$idx],
            ];
        }

        return [
            'title' => 'Network Breakdown',
            'total_label' => $isCustom ? 'Links in Range' : 'Total Links',
            'total_value' => (string) $totalCount,
            'total_count' => $totalCount,
            'is_empty' => $totalCount === 0,
            'labels' => $labels,
            'series' => $series,
            'counts' => $counts,
            'colors' => $colors,
            'legend_classes' => $legendClasses,
            'categories' => $categoriesList,
        ];
    }

    /**
     * Collect upcoming birthdays, anniversaries, and interaction follow-ups.
     *
     * @return list<array<string, mixed>>
     */
    private function collectMilestones(Carbon $today, int $windowDays = 30): array
    {
        $items = [];

        $milestoneContacts = Contact::query()
            ->with(['circles', 'addresses'])
            ->where(static function ($query): void {
                $query->whereNotNull('birthday')
                    ->orWhereNotNull('anniversary');
            })
            ->get();

        foreach ($milestoneContacts as $contact) {
            $primaryCircle = $contact->circles->first()?->name;
            $city = $this->extractCity($contact->addresses->first());

            if ($contact->birthday !== null) {
                $next = $this->nextAnnualOccurrence($contact->birthday, $today);
                $days = $this->diffCalendarDays($today, $next);

                if ($days >= 0 && $days <= $windowDays) {
                    $age = $next->year - $contact->birthday->year;
                    $titleSuffix = ($age > 0 && $age <= 150)
                        ? $this->ordinal($age).' Birthday'
                        : 'Birthday';

                    $items[] = [
                        'type' => 'birthday',
                        'contact_id' => $contact->id,
                        'contact_name' => $contact->full_name,
                        'age' => $age,
                        'title' => "{$contact->full_name} — {$titleSuffix}",
                        'subtitle' => implode(' · ', array_filter([
                            $primaryCircle ?: $contact->company,
                            $next->format('M j, Y'),
                        ])),
                        'badge' => $days === 0 ? 'Today' : ($days === 1 ? 'Tomorrow' : "In {$days} days"),
                        'badge_class' => $days <= 1 ? 'text-success' : 'text-main',
                        'icon' => 'bi-cake2-fill',
                        'date' => $next->toDateString(),
                        'days_delta' => $days,
                        'route' => 'reminders.index',
                        'url' => route('reminders.index', [], false),
                        'modal' => null,
                        'modal_fields' => null,
                    ];
                }
            }

            if ($contact->anniversary !== null) {
                $next = $this->nextAnnualOccurrence($contact->anniversary, $today);
                $days = $this->diffCalendarDays($today, $next);

                if ($days >= 0 && $days <= $windowDays) {
                    $years = $next->year - $contact->anniversary->year;
                    $titleSuffix = ($years > 0 && $years <= 150)
                        ? $this->ordinal($years).' Anniversary'
                        : 'Anniversary';

                    $items[] = [
                        'type' => 'anniversary',
                        'contact_id' => $contact->id,
                        'contact_name' => $contact->full_name,
                        'years' => $years,
                        'title' => "{$contact->full_name} — {$titleSuffix}",
                        'subtitle' => implode(' · ', array_filter([
                            $primaryCircle,
                            $city,
                            $next->format('M j, Y'),
                        ])),
                        'badge' => $days === 0 ? 'Today' : ($days === 1 ? 'Tomorrow' : "In {$days} days"),
                        'badge_class' => $days <= 1 ? 'text-success' : 'text-main',
                        'icon' => 'bi-heart-fill',
                        'date' => $next->toDateString(),
                        'days_delta' => $days,
                        'route' => 'reminders.index',
                        'url' => route('reminders.index', [], false),
                        'modal' => null,
                        'modal_fields' => null,
                    ];
                }
            }
        }

        $followups = Interaction::query()
            ->with(['contact.circles', 'contact.addresses'])
            ->whereNotNull('followup_date')
            ->whereBetween('followup_date', [
                $today->copy()->subDays(30)->toDateString(),
                $today->copy()->addDays($windowDays)->toDateString(),
            ])
            ->get();

        foreach ($followups as $interaction) {
            $contact = $interaction->contact;
            if ($contact === null || $interaction->followup_date === null) {
                continue;
            }

            $days = $this->diffCalendarDays($today, $interaction->followup_date);
            $task = trim((string) ($interaction->followup_note ?: ($interaction->summary ?: 'Follow-Up')));
            $primaryCircle = $contact->circles->first()?->name;

            if ($days < 0) {
                $badge = abs($days).'d overdue';
                $badgeClass = 'text-danger';
            } elseif ($days === 0) {
                $badge = 'Today';
                $badgeClass = 'text-success';
            } elseif ($days === 1) {
                $badge = 'Tomorrow';
                $badgeClass = 'text-warning';
            } else {
                $badge = "In {$days} days";
                $badgeClass = 'text-main';
            }

            $items[] = [
                'type' => 'followup',
                'contact_id' => $contact->id,
                'contact_name' => $contact->full_name,
                'task' => $task,
                'title' => "{$contact->full_name} — {$task}",
                'subtitle' => implode(' · ', array_filter([
                    'Follow-Up',
                    $primaryCircle,
                    $contact->job_title ?: $contact->company,
                    $interaction->followup_date->format('M j, Y'),
                ])),
                'badge' => $badge,
                'badge_class' => $badgeClass,
                'icon' => 'bi-bell-fill',
                'date' => $interaction->followup_date->toDateString(),
                'days_delta' => $days,
                'route' => 'reminders.index',
                'url' => route('reminders.index', [], false),
                'modal' => null,
                'modal_fields' => null,
            ];
        }

        $customReminders = Reminder::query()
            ->with(['contact.circles', 'contact.addresses'])
            ->where('status', Reminder::STATUS_PENDING)
            ->whereBetween('remind_date', [
                $today->copy()->subDays(30)->toDateString(),
                $today->copy()->addDays($windowDays)->toDateString(),
            ])
            ->get();

        foreach ($customReminders as $reminder) {
            $contact = $reminder->contact;
            if ($contact === null || $reminder->remind_date === null) {
                continue;
            }

            $days = $this->diffCalendarDays($today, $reminder->remind_date);
            $primaryCircle = $contact->circles->first()?->name;

            if ($days < 0) {
                $badge = abs($days).'d overdue';
                $badgeClass = 'text-danger';
            } elseif ($days === 0) {
                $badge = 'Today';
                $badgeClass = 'text-success';
            } elseif ($days === 1) {
                $badge = 'Tomorrow';
                $badgeClass = 'text-warning';
            } else {
                $badge = "In {$days} days";
                $badgeClass = 'text-main';
            }

            $icon = match ($reminder->type) {
                'Birthday' => 'bi-cake2-fill',
                'Anniversary' => 'bi-heart-fill',
                'Custom Milestone' => 'bi-stars',
                default => 'bi-bell-fill',
            };

            $items[] = [
                'type' => 'reminder',
                'contact_id' => $contact->id,
                'contact_name' => $contact->full_name,
                'task' => $reminder->title,
                'title' => "{$contact->full_name} — {$reminder->title}",
                'subtitle' => implode(' · ', array_filter([
                    $reminder->type,
                    $primaryCircle,
                    $reminder->remind_date->format('M j, Y'),
                ])),
                'badge' => $badge,
                'badge_class' => $badgeClass,
                'icon' => $icon,
                'date' => $reminder->remind_date->toDateString(),
                'days_delta' => $days,
                'route' => 'reminders.index',
                'url' => route('reminders.index', [], false),
                'modal' => null,
                'modal_fields' => null,
            ];
        }

        return $items;
    }

    /**
     * Collect birthdays, anniversaries, follow-ups, and pending reminders within an explicit date range.
     *
     * @return list<array<string, mixed>>
     */
    private function collectMilestonesInRange(Carbon $start, Carbon $end, ?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $startDay = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();
        $endTs = $endDay->copy()->endOfDay();
        $items = [];

        $milestoneContacts = Contact::query()
            ->with(['circles', 'addresses'])
            ->where(static function ($query) use ($endTs): void {
                $query->whereNull('created_at')
                    ->orWhere('created_at', '<=', $endTs);
            })
            ->where(static function ($query): void {
                $query->whereNotNull('birthday')
                    ->orWhereNotNull('anniversary');
            })
            ->get();

        foreach ($milestoneContacts as $contact) {
            $primaryCircle = $contact->circles->first()?->name;
            $city = $this->extractCity($contact->addresses->first());

            if ($contact->birthday !== null) {
                foreach ($this->annualOccurrencesInRange($contact->birthday, $startDay, $endDay) as $occurrence) {
                    $days = $this->diffCalendarDays($today, $occurrence);
                    $age = $occurrence->year - $contact->birthday->year;
                    $titleSuffix = ($age > 0 && $age <= 150)
                        ? $this->ordinal($age).' Birthday'
                        : 'Birthday';

                    if ($days < 0) {
                        $badge = $occurrence->format('M j');
                        $badgeClass = 'text-main';
                    } elseif ($days === 0) {
                        $badge = 'Today';
                        $badgeClass = 'text-success';
                    } elseif ($days === 1) {
                        $badge = 'Tomorrow';
                        $badgeClass = 'text-success';
                    } else {
                        $badge = "In {$days} days";
                        $badgeClass = 'text-main';
                    }

                    $items[] = [
                        'type' => 'birthday',
                        'contact_id' => $contact->id,
                        'contact_name' => $contact->full_name,
                        'age' => $age,
                        'title' => "{$contact->full_name} — {$titleSuffix}",
                        'subtitle' => implode(' · ', array_filter([
                            $primaryCircle ?: $contact->company,
                            $occurrence->format('M j, Y'),
                        ])),
                        'badge' => $badge,
                        'badge_class' => $badgeClass,
                        'icon' => 'bi-cake2-fill',
                        'date' => $occurrence->toDateString(),
                        'days_delta' => $days,
                        'route' => 'reminders.index',
                        'url' => route('reminders.index', [], false),
                        'modal' => null,
                        'modal_fields' => null,
                    ];
                }
            }

            if ($contact->anniversary !== null) {
                foreach ($this->annualOccurrencesInRange($contact->anniversary, $startDay, $endDay) as $occurrence) {
                    $days = $this->diffCalendarDays($today, $occurrence);
                    $years = $occurrence->year - $contact->anniversary->year;
                    $titleSuffix = ($years > 0 && $years <= 150)
                        ? $this->ordinal($years).' Anniversary'
                        : 'Anniversary';

                    if ($days < 0) {
                        $badge = $occurrence->format('M j');
                        $badgeClass = 'text-main';
                    } elseif ($days === 0) {
                        $badge = 'Today';
                        $badgeClass = 'text-success';
                    } elseif ($days === 1) {
                        $badge = 'Tomorrow';
                        $badgeClass = 'text-success';
                    } else {
                        $badge = "In {$days} days";
                        $badgeClass = 'text-main';
                    }

                    $items[] = [
                        'type' => 'anniversary',
                        'contact_id' => $contact->id,
                        'contact_name' => $contact->full_name,
                        'years' => $years,
                        'title' => "{$contact->full_name} — {$titleSuffix}",
                        'subtitle' => implode(' · ', array_filter([
                            $primaryCircle,
                            $city,
                            $occurrence->format('M j, Y'),
                        ])),
                        'badge' => $badge,
                        'badge_class' => $badgeClass,
                        'icon' => 'bi-heart-fill',
                        'date' => $occurrence->toDateString(),
                        'days_delta' => $days,
                        'route' => 'reminders.index',
                        'url' => route('reminders.index', [], false),
                        'modal' => null,
                        'modal_fields' => null,
                    ];
                }
            }
        }

        $followups = Interaction::query()
            ->with(['contact.circles', 'contact.addresses'])
            ->whereNotNull('followup_date')
            ->whereBetween('followup_date', [
                $startDay->toDateString(),
                $endDay->toDateString(),
            ])
            ->get();

        foreach ($followups as $interaction) {
            $contact = $interaction->contact;
            if ($contact === null || $interaction->followup_date === null) {
                continue;
            }

            $days = $this->diffCalendarDays($today, $interaction->followup_date);
            $task = trim((string) ($interaction->followup_note ?: ($interaction->summary ?: 'Follow-Up')));
            $primaryCircle = $contact->circles->first()?->name;

            if ($days < 0) {
                $badge = abs($days).'d overdue';
                $badgeClass = 'text-danger';
            } elseif ($days === 0) {
                $badge = 'Today';
                $badgeClass = 'text-success';
            } elseif ($days === 1) {
                $badge = 'Tomorrow';
                $badgeClass = 'text-warning';
            } else {
                $badge = "In {$days} days";
                $badgeClass = 'text-main';
            }

            $items[] = [
                'type' => 'followup',
                'contact_id' => $contact->id,
                'contact_name' => $contact->full_name,
                'task' => $task,
                'title' => "{$contact->full_name} — {$task}",
                'subtitle' => implode(' · ', array_filter([
                    'Follow-Up',
                    $primaryCircle,
                    $contact->job_title ?: $contact->company,
                    $interaction->followup_date->format('M j, Y'),
                ])),
                'badge' => $badge,
                'badge_class' => $badgeClass,
                'icon' => 'bi-bell-fill',
                'date' => $interaction->followup_date->toDateString(),
                'days_delta' => $days,
                'route' => 'reminders.index',
                'url' => route('reminders.index', [], false),
                'modal' => null,
                'modal_fields' => null,
            ];
        }

        $customReminders = Reminder::query()
            ->with(['contact.circles', 'contact.addresses'])
            ->where('status', Reminder::STATUS_PENDING)
            ->whereBetween('remind_date', [
                $startDay->toDateString(),
                $endDay->toDateString(),
            ])
            ->get();

        foreach ($customReminders as $reminder) {
            $contact = $reminder->contact;
            if ($contact === null || $reminder->remind_date === null) {
                continue;
            }

            $days = $this->diffCalendarDays($today, $reminder->remind_date);
            $primaryCircle = $contact->circles->first()?->name;

            if ($days < 0) {
                $badge = abs($days).'d overdue';
                $badgeClass = 'text-danger';
            } elseif ($days === 0) {
                $badge = 'Today';
                $badgeClass = 'text-success';
            } elseif ($days === 1) {
                $badge = 'Tomorrow';
                $badgeClass = 'text-warning';
            } else {
                $badge = "In {$days} days";
                $badgeClass = 'text-main';
            }

            $icon = match ($reminder->type) {
                'Birthday' => 'bi-cake2-fill',
                'Anniversary' => 'bi-heart-fill',
                'Custom Milestone' => 'bi-stars',
                default => 'bi-bell-fill',
            };

            $items[] = [
                'type' => 'reminder',
                'contact_id' => $contact->id,
                'contact_name' => $contact->full_name,
                'task' => $reminder->title,
                'title' => "{$contact->full_name} — {$reminder->title}",
                'subtitle' => implode(' · ', array_filter([
                    $reminder->type,
                    $primaryCircle,
                    $reminder->remind_date->format('M j, Y'),
                ])),
                'badge' => $badge,
                'badge_class' => $badgeClass,
                'icon' => $icon,
                'date' => $reminder->remind_date->toDateString(),
                'days_delta' => $days,
                'route' => 'reminders.index',
                'url' => route('reminders.index', [], false),
                'modal' => null,
                'modal_fields' => null,
            ];
        }

        return $items;
    }

    /**
     * Find all annual occurrences of a birthday/anniversary falling within [$start, $end].
     *
     * @return list<Carbon>
     */
    private function annualOccurrencesInRange(Carbon $originalDate, Carbon $start, Carbon $end): array
    {
        $startDay = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();
        $month = $originalDate->month;
        $day = $originalDate->day;
        $occurrences = [];

        for ($year = $startDay->year; $year <= $endDay->year; $year++) {
            $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
            $candidate = Carbon::create($year, $month, min($day, $daysInMonth))->startOfDay();

            if ($candidate->gte($startDay) && $candidate->lte($endDay)) {
                $occurrences[] = $candidate;
            }
        }

        return $occurrences;
    }

    /**
     * Collect overdue, due-this-week, and upcoming-7-day contacts relative to a reference date.
     *
     * @return array{
     *     overdue: list<array<string, mixed>>,
     *     due_this_week: list<array<string, mixed>>,
     *     upcoming_7d: list<array<string, mixed>>
     * }
     */
    private function collectCadenceStatuses(Carbon $referenceDate): array
    {
        $refDay = $referenceDate->copy()->startOfDay();
        $refEnd = $referenceDate->copy()->endOfDay();

        $contacts = Contact::query()
            ->with(['circles', 'addresses'])
            ->where('cadence_enabled', true)
            ->where(static function ($query) use ($refEnd): void {
                $query->whereNull('created_at')
                    ->orWhere('created_at', '<=', $refEnd);
            })
            ->get();

        $overdue = [];
        $dueThisWeek = [];
        $upcoming7d = [];

        foreach ($contacts as $contact) {
            $dueDate = $this->resolveEffectiveDueDate($contact);
            if ($dueDate === null) {
                continue;
            }

            $daysDelta = $this->diffCalendarDays($refDay, $dueDate);
            $entry = [
                'contact' => $contact,
                'primary_circle' => $contact->circles->first()?->name,
                'cadence_days' => $contact->effectiveCadenceDays(),
                'city' => $this->extractCity($contact->addresses->first()),
                'due_date' => $dueDate,
                'days_delta' => $daysDelta,
            ];

            if ($daysDelta < 0) {
                $overdue[] = $entry;
            } elseif ($daysDelta <= $contact->dueSoonWindowDays()) {
                $dueThisWeek[] = $entry;
            }

            if ($daysDelta >= 0 && $daysDelta <= 7) {
                $upcoming7d[] = $entry;
            }
        }

        return [
            'overdue' => $overdue,
            'due_this_week' => $dueThisWeek,
            'upcoming_7d' => $upcoming7d,
        ];
    }

    /**
     * Resolve a contact's effective next check-in due date.
     */
    private function resolveEffectiveDueDate(Contact $contact): ?Carbon
    {
        return $contact->effectiveNextCheckinDate();
    }

    /**
     * Build evenly spaced checkpoints across a date range for sparklines.
     *
     * @return list<Carbon>
     */
    private function buildCheckpoints(Carbon $start, Carbon $end, int $points = 12): array
    {
        $startDay = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();
        $totalSpanDays = max(0, $this->diffCalendarDays($startDay, $endDay));
        $checkpoints = [];

        for ($i = 0; $i < $points; $i++) {
            if ($i === $points - 1) {
                $checkpoints[] = $endDay->copy();
            } else {
                $offset = (int) round(($totalSpanDays * $i) / max(1, $points - 1));
                $checkpoints[] = $startDay->copy()->addDays($offset);
            }
        }

        return $checkpoints;
    }

    /**
     * Compute signed integer calendar days from $from to $to ($to - $from).
     */
    private function diffCalendarDays(Carbon $from, Carbon $to): int
    {
        return (int) round($from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay(), false));
    }

    /**
     * Compute the next annual occurrence of a birthday or anniversary on or after $today.
     */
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

    /**
     * Format an integer as an English ordinal (e.g., 1st, 2nd, 3rd, 34th).
     */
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

    /**
     * Extract a clean city/country label from a contact address if available.
     */
    private function extractCity(?ContactAddress $address): ?string
    {
        if ($address === null) {
            return null;
        }

        $city = trim((string) ($address->city ?? ''));
        if ($city !== '') {
            return $city;
        }

        $country = trim((string) ($address->country ?? ''));

        return $country !== '' ? $country : null;
    }

    /**
     * Format featured milestone metadata for the highlight response.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function formatFeaturedItem(array $item): array
    {
        return [
            'type' => $item['type'],
            'contact_id' => $item['contact_id'],
            'title' => $item['title'],
            'date' => $item['date'],
            'days_delta' => $item['days_delta'],
        ];
    }

    /**
     * Compute integer percentages that sum strictly to 100 via largest-remainder rounding.
     *
     * @param  list<int>  $counts
     * @return list<int>
     */
    private function calculateRoundedPercentages(array $counts, int $total): array
    {
        if ($total <= 0) {
            return array_fill(0, count($counts), 0);
        }

        $floors = [];
        $remainders = [];

        foreach ($counts as $idx => $count) {
            $exact = ($count / $total) * 100;
            $floorVal = (int) floor($exact);
            $floors[$idx] = $floorVal;
            $remainders[$idx] = $exact - $floorVal;
        }

        $diff = 100 - array_sum($floors);
        if ($diff > 0) {
            $indices = array_keys($remainders);
            usort($indices, static function (int $a, int $b) use ($remainders): int {
                return $remainders[$b] <=> $remainders[$a];
            });

            for ($i = 0; $i < $diff && $i < count($indices); $i++) {
                $floors[$indices[$i]]++;
            }
        }

        return array_values($floors);
    }
}
