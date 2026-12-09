<?php

namespace App\Services;

use App\Models\Contact;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class CheckinIcsService
{
    public function buildFilename(Contact $contact, Carbon $dueDate): string
    {
        $prefix = 'ppn-checkin-'.$contact->id.'-';
        $dateSuffix = '-'.$dueDate->format('Ymd').'.ics';
        $maxSlugLength = max(1, 64 - strlen($prefix) - strlen($dateSuffix));
        $slug = Str::slug((string) $contact->full_name);

        if ($slug === '') {
            return 'ppn-checkin-'.$contact->id.$dateSuffix;
        }

        $trimmedSlug = rtrim(substr($slug, 0, $maxSlugLength), '-');

        if ($trimmedSlug === '') {
            return 'ppn-checkin-'.$contact->id.$dateSuffix;
        }

        return $prefix.$trimmedSlug.$dateSuffix;
    }

    public function buildInvite(Contact $contact, Carbon $checkinStart, string $ownerEmail, string $ownerName): string
    {
        $contact->loadMissing(['circles', 'phones', 'emails']);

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

        $summaryText = 'Check-In: '.$contact->full_name;
        $escapedSummary = $this->escapeText($summaryText);

        $descriptionLines = [
            'Contact: '.$contact->full_name,
        ];

        $roleParts = array_filter([
            $contact->job_title ? trim((string) $contact->job_title) : null,
            $contact->company ? trim((string) $contact->company) : null,
        ]);
        if ($roleParts !== []) {
            $descriptionLines[] = 'Role: '.implode(', ', $roleParts);
        }

        if ($contact->circles->isNotEmpty()) {
            $descriptionLines[] = 'Circles: '.$contact->circles->pluck('name')->implode(', ');
        }

        $cadenceDays = $contact->effectiveCadenceDays();
        if ($cadenceDays !== null) {
            $descriptionLines[] = "Cadence: Every {$cadenceDays} days";
        }

        $primaryPhone = $contact->phones->firstWhere('is_primary', true) ?? $contact->phones->first();
        if ($primaryPhone && trim((string) $primaryPhone->number) !== '') {
            $descriptionLines[] = 'Phone: '.trim((string) $primaryPhone->number);
        }

        $primaryEmail = $contact->emails->firstWhere('is_primary', true) ?? $contact->emails->first();
        if ($primaryEmail && trim((string) $primaryEmail->address) !== '') {
            $descriptionLines[] = 'Email: '.trim((string) $primaryEmail->address);
        }

        $descriptionLines[] = 'Open Reconnect Queue: '.rtrim($appUrl, '/').'/reconnect';
        $escapedDescription = $this->escapeText(implode("\n", $descriptionLines));

        $startUtc = $checkinStart->copy()->utc();
        $endUtc = $startUtc->copy()->addMinutes(30);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Private Personal Network//Check-In Invite//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:REQUEST',
            'BEGIN:VEVENT',
            'UID:ppn-checkin-'.$contact->id.'-'.$checkinStart->format('Ymd').'@'.$host,
            'DTSTAMP:'.now('UTC')->format('Ymd\THis\Z'),
            'SEQUENCE:0',
            'STATUS:CONFIRMED',
            'DTSTART:'.$startUtc->format('Ymd\THis\Z'),
            'DTEND:'.$endUtc->format('Ymd\THis\Z'),
            'TRANSP:OPAQUE',
            'ORGANIZER;CN="'.$this->escapeParam($fromName).'":mailto:'.$this->sanitizeSingleLine($fromAddress),
            'ATTENDEE;CN="'.$this->escapeParam($cleanOwnerName).'";ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:'.$cleanOwnerEmail,
            'SUMMARY:'.$escapedSummary,
            'DESCRIPTION:'.$escapedDescription,
        ];

        foreach (['-PT1H', '-PT15M'] as $trigger) {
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
            $maxOctets = 74;
        }

        if ($remaining !== '') {
            $chunks[] = $remaining;
        }

        return implode("\r\n ", $chunks);
    }
}

