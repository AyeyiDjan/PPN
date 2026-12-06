<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\ContactAddress;
use App\Models\ContactEmail;
use App\Models\ContactPhone;
use App\Models\ContactSocial;
use RuntimeException;

class ContactExportService
{
    /**
     * @var list<string>
     */
    private const CSV_HEADERS = [
        'Full Name',
        'Nickname',
        'Circle',
        'Tag',
        'Phone Number',
        'Phone Type',
        'Email Address',
        'Email Type',
        'Company',
        'Job Title',
        'Gender',
        'Birthday',
        'Anniversary',
        'Street',
        'City',
        'State',
        'Country',
        'Postal Code',
        'LinkedIn URL',
        'Website URL',
        'Cadence Days',
        'Favorite',
        'Bio / Notes',
    ];

    public function __construct(private readonly ContactService $contactService)
    {
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportCsv(array $filters = []): string
    {
        $contacts = $this->contactService->buildListQuery($filters)->get();

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to open memory stream for CSV export.');
        }

        try {
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, self::CSV_HEADERS, ',', '"', '\\');

            foreach ($contacts as $contact) {
                /** @var ContactPhone|null $primaryPhone */
                $primaryPhone = $contact->phones->firstWhere('is_primary', true) ?? $contact->phones->first();

                /** @var ContactEmail|null $primaryEmail */
                $primaryEmail = $contact->emails->firstWhere('is_primary', true) ?? $contact->emails->first();

                /** @var ContactAddress|null $firstAddress */
                $firstAddress = $contact->addresses->first();

                $linkedinUrl = $contact->socials->first(
                    static fn (ContactSocial $social): bool => strtolower((string) $social->platform) === 'linkedin'
                )?->url ?? '';

                $websiteUrl = $contact->socials->first(
                    static fn (ContactSocial $social): bool => strtolower((string) $social->platform) === 'website'
                )?->url ?? '';

                $circles = $contact->circles->pluck('name')->implode(', ');
                $tags = $contact->tags->pluck('name')->implode(', ');

                $row = [
                    $contact->full_name ?? '',
                    $contact->nickname ?? '',
                    $circles,
                    $tags,
                    $primaryPhone?->number ?? '',
                    $primaryPhone?->type ?? '',
                    $primaryEmail?->address ?? '',
                    $primaryEmail?->type ?? '',
                    $contact->company ?? '',
                    $contact->job_title ?? '',
                    $contact->gender ?? '',
                    $contact->birthday?->format('Y-m-d') ?? '',
                    $contact->anniversary?->format('Y-m-d') ?? '',
                    $firstAddress?->street ?? '',
                    $firstAddress?->city ?? '',
                    $firstAddress?->state ?? '',
                    $firstAddress?->country ?? '',
                    $firstAddress?->postal_code ?? '',
                    $linkedinUrl,
                    $websiteUrl,
                    $contact->cadence_days !== null ? (string) $contact->cadence_days : '',
                    $contact->is_favorite ? 'Yes' : 'No',
                    $contact->bio ?? '',
                ];

                $safeRow = array_map(fn (string $cell): string => $this->neutralizeCsvFormula($cell), $row);
                fputcsv($stream, $safeRow, ',', '"', '\\');
            }

            rewind($stream);
            $csv = stream_get_contents($stream);

            return $csv !== false ? $csv : '';
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportVcf(array $filters = []): string
    {
        $contacts = $this->contactService->buildListQuery($filters)->get();
        $cards = [];

        foreach ($contacts as $contact) {
            $lines = [
                'BEGIN:VCARD',
                'VERSION:3.0',
                'FN:'.$this->escapeVcf((string) $contact->full_name),
            ];

            [$firstName, $lastName] = $this->splitFullName((string) $contact->full_name);
            $lines[] = 'N:'.$this->escapeVcf($lastName).';'.$this->escapeVcf($firstName).';;;';

            if (! empty($contact->nickname)) {
                $lines[] = 'NICKNAME:'.$this->escapeVcf((string) $contact->nickname);
            }

            if (! empty($contact->company)) {
                $lines[] = 'ORG:'.$this->escapeVcf((string) $contact->company);
            }

            if (! empty($contact->job_title)) {
                $lines[] = 'TITLE:'.$this->escapeVcf((string) $contact->job_title);
            }

            if (! empty($contact->gender)) {
                $genderCode = match (strtolower(trim((string) $contact->gender))) {
                    'female' => 'F',
                    'male' => 'M',
                    'non-binary' => 'O',
                    'prefer not to say' => 'U',
                    default => $this->escapeVcf((string) $contact->gender),
                };
                $lines[] = 'GENDER:'.$genderCode;
            }

            foreach ($contact->phones as $phone) {
                $typeParam = match (strtolower(trim((string) $phone->type))) {
                    'whatsapp' => 'WHATSAPP,CELL',
                    'work' => 'WORK',
                    'home' => 'HOME',
                    'other' => 'OTHER',
                    default => 'CELL',
                };
                if ($phone->is_primary) {
                    $typeParam .= ',PREF';
                }
                $lines[] = 'TEL;TYPE='.$typeParam.':'.$this->escapeVcf((string) $phone->number);
            }

            foreach ($contact->emails as $email) {
                $typeParam = match (strtolower(trim((string) $email->type))) {
                    'work' => 'INTERNET,WORK',
                    'other' => 'INTERNET,OTHER',
                    default => 'INTERNET,HOME',
                };
                if ($email->is_primary) {
                    $typeParam .= ',PREF';
                }
                $lines[] = 'EMAIL;TYPE='.$typeParam.':'.$this->escapeVcf((string) $email->address);
            }

            foreach ($contact->addresses as $address) {
                $typeParam = match (strtolower(trim((string) $address->label))) {
                    'work' => 'WORK',
                    'other' => 'OTHER',
                    default => 'HOME',
                };
                $lines[] = 'ADR;TYPE='.$typeParam.':;;'
                    .$this->escapeVcf((string) ($address->street ?? '')).';'
                    .$this->escapeVcf((string) ($address->city ?? '')).';'
                    .$this->escapeVcf((string) ($address->state ?? '')).';'
                    .$this->escapeVcf((string) ($address->postal_code ?? '')).';'
                    .$this->escapeVcf((string) ($address->country ?? ''));
            }

            if ($contact->birthday !== null) {
                $lines[] = 'BDAY:'.$contact->birthday->format('Y-m-d');
            }

            if ($contact->anniversary !== null) {
                $lines[] = 'ANNIVERSARY:'.$contact->anniversary->format('Y-m-d');
            }

            foreach ($contact->socials as $social) {
                $platform = trim((string) $social->platform);
                $typeAttr = $platform !== '' ? ';TYPE='.preg_replace('/[^A-Za-z0-9_-]/', '', $platform) : '';
                $lines[] = 'URL'.$typeAttr.':'.$this->escapeVcf((string) $social->url);
            }

            $categories = array_merge(
                $contact->circles->pluck('name')->all(),
                $contact->tags->pluck('name')->all()
            );
            $categories = array_values(array_unique(array_filter(array_map('trim', $categories))));
            if ($categories !== []) {
                $escapedCats = array_map(fn (string $cat): string => $this->escapeVcf($cat), $categories);
                $lines[] = 'CATEGORIES:'.implode(',', $escapedCats);
            }

            if (! empty($contact->bio)) {
                $lines[] = 'NOTE:'.$this->escapeVcf((string) $contact->bio);
            }

            $rev = ($contact->updated_at ?? now())->utc()->format('Ymd\THis\Z');
            $lines[] = 'REV:'.$rev;
            $lines[] = 'END:VCARD';

            $cards[] = implode("\r\n", $lines);
        }

        if ($cards === []) {
            return '';
        }

        return implode("\r\n", $cards)."\r\n";
    }

    private function neutralizeCsvFormula(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $firstChar = $value[0];
        if (in_array($firstChar, ['=', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        if (($firstChar === '+' || $firstChar === '-') && preg_match('/^[+-]?[\d\s().-]+$/', $value) !== 1) {
            return "'".$value;
        }

        return $value;
    }

    private function escapeVcf(string $value): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $value);

        return strtr($normalized, [
            '\\' => '\\\\',
            "\n" => '\n',
            ',' => '\,',
            ';' => '\;',
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitFullName(string $fullName): array
    {
        $trimmed = trim($fullName);
        if ($trimmed === '') {
            return ['', ''];
        }

        $lastSpace = mb_strrpos($trimmed, ' ');
        if ($lastSpace === false) {
            return [$trimmed, ''];
        }

        $first = trim(mb_substr($trimmed, 0, $lastSpace));
        $last = trim(mb_substr($trimmed, $lastSpace + 1));

        return [$first, $last];
    }
}
