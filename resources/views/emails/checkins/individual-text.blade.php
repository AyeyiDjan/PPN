{{ $heading }} ({{ $badge }})
{{ str_repeat('=', strlen($heading) + strlen($badge) + 3) }}

Hi {{ $ownerName }},

Contact: {{ $contact->full_name }}
@if ($contact->job_title || $contact->company)
Role: {{ collect([$contact->job_title, $contact->company])->filter()->implode(' · ') }}
@endif
@if (!empty($queueItem['circles']))
Circles: {{ collect($queueItem['circles'])->pluck('name')->implode(', ') }}
@endif
Scheduled: {{ $checkinDateLabel }} at {{ $checkinTimeLabel }}
@if (!empty($queueItem['cadence_days']))
Cadence: Every {{ $queueItem['cadence_days'] }} days
@endif
Last Contacted: {{ $queueItem['last_contacted_label'] ?? 'Never' }}
@php
    $primaryPhone = $contact->phones->firstWhere('is_primary', true) ?? $contact->phones->first();
    $primaryEmail = $contact->emails->firstWhere('is_primary', true) ?? $contact->emails->first();
@endphp
@if ($primaryPhone && trim((string) $primaryPhone->number) !== '')
Phone: {{ $primaryPhone->number }}
@endif
@if ($primaryEmail && trim((string) $primaryEmail->address) !== '')
Email: {{ $primaryEmail->address }}
@endif

Calendar invite attached:
An .ics calendar invite ({{ $icsFilename }}) is attached to this email so you can add this check-in to your calendar.

Log Check-In: {{ $reconnectUrl }}

