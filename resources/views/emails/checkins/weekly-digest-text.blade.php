This Week's Keep-in-Touch Check-Ins ({{ $weekRangeLabel }})
==============================================================

Hi {{ $ownerName }},

You have {{ $totalCount }} {{ $totalCount === 1 ? 'check-in' : 'check-ins' }} for this week:
@if (count($overdueItems) > 0)

OVERDUE ({{ count($overdueItems) }})
@foreach ($overdueItems as $item)
@php
    $circles = collect($item['circles'] ?? [])->pluck('name')->implode(', ');
    $timeFormatted = \Illuminate\Support\Carbon::createFromFormat('H:i', $item['effective_checkin_time'] ?? '10:00')->format('g:i A');
@endphp
- {{ $item['full_name'] }} [{{ $item['status_label'] }}]@if ($circles !== '') · {{ $circles }}@endif
  Due: {{ $item['next_checkin_label'] }} at {{ $timeFormatted }} · Last contacted: {{ $item['last_contacted_label'] ?? 'Never' }}
@endforeach
@endif
@if (count($upcomingItems) > 0)

DUE THIS WEEK ({{ count($upcomingItems) }})
@foreach ($upcomingItems as $item)
@php
    $circles = collect($item['circles'] ?? [])->pluck('name')->implode(', ');
    $timeFormatted = \Illuminate\Support\Carbon::createFromFormat('H:i', $item['effective_checkin_time'] ?? '10:00')->format('g:i A');
@endphp
- {{ $item['full_name'] }} [{{ $item['status_label'] }}]@if ($circles !== '') · {{ $circles }}@endif
  Scheduled: {{ $item['next_checkin_label'] }} at {{ $timeFormatted }} · Last contacted: {{ $item['last_contacted_label'] ?? 'Never' }}
@endforeach
@endif

Open Reconnect Queue: {{ $reconnectUrl }}

