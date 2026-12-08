{{ $leadTimeHeading }} ({{ $leadTimeBadge }})
{{ str_repeat('=', strlen($leadTimeHeading) + strlen($leadTimeBadge) + 3) }}

Hi {{ $ownerName }},

Title: {{ $reminder->title }}
Type: {{ $reminder->type }}
@if ($contact)
Contact: {{ $contact->full_name }}@if ($contact->job_title || $contact->company) ({{ collect([$contact->job_title, $contact->company])->filter()->implode(' · ') }})@endif

@if ($contact->relationLoaded('circles') && $contact->circles->isNotEmpty())
Circles: {{ $contact->circles->pluck('name')->implode(', ') }}
@endif
@endif
Date: {{ $remindDateLabel }}@if ($remindTimeLabel) at {{ $remindTimeLabel }}@endif

Recurrence: {{ $recurrenceLabel }}
@if ($reminder->notes)

Notes:
{{ $reminder->notes }}
@endif

Calendar invite attached:
An .ics calendar invite ({{ $icsFilename }}) is attached to this email so you can add or update this reminder on your calendar.

View reminders: {{ $remindersUrl }}
