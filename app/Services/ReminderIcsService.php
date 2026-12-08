<?php

namespace App\Services;

use App\Models\Reminder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ReminderIcsService
{
    public function buildFilename(Reminder $reminder): string
    {
        $prefix = 'ppn-reminder-'.$reminder->id.'-';
        $suffix = '.ics';
        $maxSlugLength = max(1, 64 - strlen($prefix) - strlen($suffix));
        $slug = Str::slug((string) $reminder->title);

        if ($slug === '') {
            return 'ppn-reminder-'.$reminder->id.$suffix;
        }

        $trimmedSlug = rtrim(substr($slug, 0, $maxSlugLength), '-');

        if ($trimmedSlug === '') {
            return 'ppn-reminder-'.$reminder->id.$suffix;
        }

        return $prefix.$trimmedSlug.$suffix;
    }

    public function buildInvite(Reminder $reminder, string $ownerEmail, string $ownerName): string
    {
        $reminder->loadMissing('contact');

        $appUrl = (string) config('app.url', 'http://localhost');
        $parsedHost = parse_url($appUrl, PHP_URL_HOST);
        $host = is_string($parsedHost) && $parsedHost !== '' ? $parsedHost : 'privatenetwork.local';

        $fromAddress = trim((string) config('mail.from.address', 'noreply@privatenetwork.local'));
        if ($fromAddress === '' || ! filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            $fromAddress = 'noreply@privatenetwork.local';
        }
        $fromName = trim((string) config('mail.from.name', config('app.name', 'PPN')));
        if ($fromName === '') {
            $fromName = (string) config('app.name', 'PPN');
        }

        $cleanOwnerEmail = $this->sanitizeSingleLine($ownerEmail);
        $cleanOwnerName = trim($ownerName) !== '' ? trim($ownerName) : $cleanOwnerEmail;

        $contact = $reminder->contact;
        $contactName = trim((string) ($contact?->full_name ?? 'Contact'));
        $summaryText = $contactName !== '' ? "{$contactName} — {$reminder->title}" : (string) $reminder->title;
        $escapedSummary = $this->escapeText($summaryText);

        $descriptionLines = [
            'Contact: '.$contactName,
        ];
        if ($contact && ($contact->job_title || $contact->company)) {
            $roleParts = array_filter([
                $contact->job_title ? trim((string) $contact->job_title) : null,
                $contact->company ? trim((string) $contact->company) : null,
            ]);
            if ($roleParts !== []) {
                $descriptionLines[] = 'Role: '.implode(', ', $roleParts);
            }
        }
        $descriptionLines[] = 'Type: '.$reminder->type;
        if ($reminder->notes !== null && trim($reminder->notes) !== '') {
            $descriptionLines[] = 'Notes: '.trim($reminder->notes);
        }
        $descriptionLines[] = 'View in PPN: '.rtrim($appUrl, '/').'/reminders';
        $escapedDescription = $this->escapeText(implode("\n", $descriptionLines));

        $sequence = 0;
        if ($reminder->created_at !== null && $reminder->updated_at !== null) {
            $sequence = max(0, (int) floor($reminder->created_at->diffInSeconds($reminder->updated_at, false)));
        }

        $remindDate = $reminder->remind_date?->copy()->startOfDay() ?? Carbon::today()->startOfDay();
        $hasTime = is_string($reminder->remind_time) && preg_match('/^\d{2}:\d{2}$/', trim($reminder->remind_time)) === 1;

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Private Personal Network//Reminder Invite//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:REQUEST',
            'BEGIN:VEVENT',
            'UID:ppn-reminder-'.$reminder->id.'@'.$host,
            'DTSTAMP:'.now('UTC')->format('Ymd\THis\Z'),
            'SEQUENCE:'.$sequence,
            'STATUS:CONFIRMED',
        ];

        if ($hasTime) {
            $timezone = (string) config('app.timezone', 'UTC');
            $startLocal = Carbon::createFromFormat(
                'Y-m-d H:i',
                $remindDate->toDateString().' '.trim((string) $reminder->remind_time),
                $timezone
            );
            $startUtc = $startLocal->copy()->utc();
            $endUtc = $startUtc->copy()->addMinutes(30);

            $lines[] = 'DTSTART:'.$startUtc->format('Ymd\THis\Z');
            $lines[] = 'DTEND:'.$endUtc->format('Ymd\THis\Z');
            $lines[] = 'TRANSP:OPAQUE';
        } else {
            $lines[] = 'DTSTART;VALUE=DATE:'.$remindDate->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:'.$remindDate->copy()->addDay()->format('Ymd');
            $lines[] = 'TRANSP:TRANSPARENT';
        }

        $lines[] = 'ORGANIZER;CN="'.$this->escapeParam($fromName).'":mailto:'.$this->sanitizeSingleLine($fromAddress);
        $lines[] = 'ATTENDEE;CN="'.$this->escapeParam($cleanOwnerName).'";ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:'.$cleanOwnerEmail;
        $lines[] = 'SUMMARY:'.$escapedSummary;
        $lines[] = 'DESCRIPTION:'.$escapedDescription;

        if ($reminder->recurrence === 'yearly') {
            $lines[] = 'RRULE:FREQ=YEARLY';
        } elseif ($reminder->recurrence === 'monthly') {
            $lines[] = 'RRULE:FREQ=MONTHLY';
        } elseif ($reminder->recurrence === 'quarterly') {
            $lines[] = 'RRULE:FREQ=MONTHLY;INTERVAL=3';
        }

        $leadTimes = is_array($reminder->lead_times) ? array_values(array_unique($reminder->lead_times)) : [];
        $emittedTriggers = [];
        foreach ($leadTimes as $leadTime) {
            $trigger = match ($leadTime) {
                '7_days' => '-P7D',
                '1_day' => '-P1D',
                'day_of' => $hasTime ? '-PT15M' : 'PT0S',
                '1_hour' => $hasTime ? '-PT1H' : null,
                '15_mins' => $hasTime ? '-PT15M' : null,
                default => null,
            };

            if ($trigger === null || in_array($trigger, $emittedTriggers, true)) {
                continue;
            }

            $emittedTriggers[] = $trigger;

            $lines[] = 'BEGIN:VALARM';
            $lines[] = 'ACTION:DISPLAY';
            $lines[] = 'DESCRIPTION:'.$escapedSummary;
            $lines[] = 'TRIGGER:'.$trigger;
            $lines[] = 'END:VALARM';
        }

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        $folded = array_map(fn (string $line): string => $this->foldLine($line), $lines);

        return implode("\r\n", $folded)."\r\n";
    }

    private function escapeText(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\r", "\n"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'],
            $value
        );
    }

    private function escapeParam(string $value): string
    {
        return str_replace(['"', "\r", "\n"], ["'", ' ', ' '], trim($value));
    }

    private function sanitizeSingleLine(string $value): string
    {
        return str_replace(["\r", "\n"], '', trim($value));
    }

    private function foldLine(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $chunks = [];
        $remaining = $line;
        $maxOctets = 75;

        while (strlen($remaining) > $maxOctets) {
            $slice = mb_strcut($remaining, 0, $maxOctets, 'UTF-8');
            if ($slice === '') {
                $slice = substr($remaining, 0, $maxOctets);
            }
            $chunks[] = $slice;
            $remaining = substr($remaining, strlen($slice));
            $maxOctets = 74; // Account for leading single space on continuation lines.
        }

        if ($remaining !== '') {
            $chunks[] = $remaining;
        }

        return implode("\r\n ", $chunks);
    }
}
