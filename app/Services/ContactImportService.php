<?php

namespace App\Services;

use App\Models\Circle;
use App\Models\Contact;
use App\Models\Tag;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class ContactImportService
{
    private const MAX_ROWS = 10000;

    private const VALIDATION_ROWS = 500;

    private const MAX_XML_ENTRY_BYTES = 10485760; // 10 MB

    /**
     * Canonical template columns in exact workbook/CSV order.
     *
     * @var list<array{key: string, header: string, required: bool, guidance: string, width: int}>
     */
    private const COLUMNS = [
        [
            'key' => 'full_name',
            'header' => 'Full Name *',
            'required' => true,
            'guidance' => 'REQUIRED — Full name (e.g. Adaeze Okafor)',
            'width' => 28,
        ],
        [
            'key' => 'nickname',
            'header' => 'Nickname',
            'required' => false,
            'guidance' => 'Optional short name or alias',
            'width' => 18,
        ],
        [
            'key' => 'circle',
            'header' => 'Circle',
            'required' => false,
            'guidance' => 'Select from dropdown or (None); separate multiple with commas',
            'width' => 24,
        ],
        [
            'key' => 'tag',
            'header' => 'Tag',
            'required' => false,
            'guidance' => 'Select from dropdown or (None); separate multiple with commas',
            'width' => 24,
        ],
        [
            'key' => 'phone_number',
            'header' => 'Phone Number',
            'required' => false,
            'guidance' => 'e.g. +234 803 412 8890',
            'width' => 22,
        ],
        [
            'key' => 'phone_type',
            'header' => 'Phone Type',
            'required' => false,
            'guidance' => 'Mobile, WhatsApp, Work, Home, Other',
            'width' => 16,
        ],
        [
            'key' => 'email_address',
            'header' => 'Email Address',
            'required' => false,
            'guidance' => 'e.g. adaeze@example.com',
            'width' => 28,
        ],
        [
            'key' => 'email_type',
            'header' => 'Email Type',
            'required' => false,
            'guidance' => 'Personal, Work, Other',
            'width' => 15,
        ],
        [
            'key' => 'company',
            'header' => 'Company',
            'required' => false,
            'guidance' => 'Organization or company',
            'width' => 22,
        ],
        [
            'key' => 'job_title',
            'header' => 'Job Title',
            'required' => false,
            'guidance' => 'Role or position',
            'width' => 22,
        ],
        [
            'key' => 'gender',
            'header' => 'Gender',
            'required' => false,
            'guidance' => 'Select or (None)',
            'width' => 18,
        ],
        [
            'key' => 'birthday',
            'header' => 'Birthday',
            'required' => false,
            'guidance' => 'YYYY-MM-DD (e.g. 1992-12-05)',
            'width' => 18,
        ],
        [
            'key' => 'anniversary',
            'header' => 'Anniversary',
            'required' => false,
            'guidance' => 'YYYY-MM-DD (e.g. 2020-08-14)',
            'width' => 18,
        ],
        [
            'key' => 'street',
            'header' => 'Street',
            'required' => false,
            'guidance' => 'Street address',
            'width' => 26,
        ],
        [
            'key' => 'city',
            'header' => 'City',
            'required' => false,
            'guidance' => 'City',
            'width' => 16,
        ],
        [
            'key' => 'state',
            'header' => 'State',
            'required' => false,
            'guidance' => 'State or province',
            'width' => 16,
        ],
        [
            'key' => 'country',
            'header' => 'Country',
            'required' => false,
            'guidance' => 'Country',
            'width' => 16,
        ],
        [
            'key' => 'postal_code',
            'header' => 'Postal Code',
            'required' => false,
            'guidance' => 'ZIP / postal code',
            'width' => 15,
        ],
        [
            'key' => 'linkedin_url',
            'header' => 'LinkedIn URL',
            'required' => false,
            'guidance' => 'https://linkedin.com/in/...',
            'width' => 28,
        ],
        [
            'key' => 'website_url',
            'header' => 'Website URL',
            'required' => false,
            'guidance' => 'https://example.com',
            'width' => 26,
        ],
        [
            'key' => 'cadence_days',
            'header' => 'Cadence Days',
            'required' => false,
            'guidance' => 'Days (1-3650) or blank for circle default',
            'width' => 20,
        ],
        [
            'key' => 'is_favorite',
            'header' => 'Favorite',
            'required' => false,
            'guidance' => 'Yes or No',
            'width' => 12,
        ],
        [
            'key' => 'bio',
            'header' => 'Bio / Notes',
            'required' => false,
            'guidance' => 'How you met, background, or context',
            'width' => 36,
        ],
    ];

    /**
     * Header alias lookup (normalized key => canonical key).
     *
     * @var array<string, string>
     */
    private const HEADER_ALIASES = [
        'full_name' => 'full_name',
        'fullname' => 'full_name',
        'name' => 'full_name',
        'contact_name' => 'full_name',
        'nickname' => 'nickname',
        'alias' => 'nickname',
        'circle' => 'circle',
        'circles' => 'circle',
        'group' => 'circle',
        'tag' => 'tag',
        'tags' => 'tag',
        'labels' => 'tag',
        'phone_number' => 'phone_number',
        'phonenumber' => 'phone_number',
        'phone' => 'phone_number',
        'mobile' => 'phone_number',
        'telephone' => 'phone_number',
        'phone_type' => 'phone_type',
        'phonetype' => 'phone_type',
        'email_address' => 'email_address',
        'emailaddress' => 'email_address',
        'email' => 'email_address',
        'e_mail' => 'email_address',
        'email_type' => 'email_type',
        'emailtype' => 'email_type',
        'company' => 'company',
        'organization' => 'company',
        'organisation' => 'company',
        'job_title' => 'job_title',
        'jobtitle' => 'job_title',
        'title' => 'job_title',
        'role' => 'job_title',
        'gender' => 'gender',
        'birthday' => 'birthday',
        'birth_date' => 'birthday',
        'dob' => 'birthday',
        'anniversary' => 'anniversary',
        'street' => 'street',
        'address' => 'street',
        'street_address' => 'street',
        'city' => 'city',
        'state' => 'state',
        'province' => 'state',
        'country' => 'country',
        'postal_code' => 'postal_code',
        'postalcode' => 'postal_code',
        'zip' => 'postal_code',
        'zip_code' => 'postal_code',
        'linkedin_url' => 'linkedin_url',
        'linkedin' => 'linkedin_url',
        'website_url' => 'website_url',
        'website' => 'website_url',
        'url' => 'website_url',
        'cadence_days' => 'cadence_days',
        'cadence' => 'cadence_days',
        'is_favorite' => 'is_favorite',
        'favorite' => 'is_favorite',
        'favourite' => 'is_favorite',
        'bio' => 'bio',
        'bio_notes' => 'bio',
        'notes' => 'bio',
        'note' => 'bio',
        'first_name' => 'first_name',
        'firstname' => 'first_name',
        'given_name' => 'first_name',
        'last_name' => 'last_name',
        'lastname' => 'last_name',
        'family_name' => 'last_name',
        'surname' => 'last_name',
    ];

    public function __construct(private readonly ContactService $contactService)
    {
    }

    public function generateXlsxTemplate(): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to generate Excel templates.');
        }

        $circles = Circle::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->values()
            ->all();

        $tags = Tag::query()
            ->orderBy('name')
            ->pluck('name')
            ->values()
            ->all();

        $tmpPath = tempnam(sys_get_temp_dir(), 'ppn_xlsx_');
        if ($tmpPath === false) {
            throw new RuntimeException('Unable to allocate temporary file for Excel template.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpPath);
            throw new RuntimeException('Unable to create Excel template archive.');
        }

        try {
            $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
            $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
            $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml());
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
            $zip->addFromString('xl/styles.xml', $this->buildStylesXml());
            $zip->addFromString('xl/worksheets/sheet1.xml', $this->buildContactsSheetXml($circles, $tags));
            $zip->addFromString('xl/worksheets/sheet2.xml', $this->buildOptionsSheetXml($circles, $tags));
            $zip->close();

            $binary = file_get_contents($tmpPath);
            if ($binary === false) {
                throw new RuntimeException('Unable to read generated Excel template.');
            }

            return $binary;
        } finally {
            @unlink($tmpPath);
        }
    }

    public function generateCsvTemplate(): string
    {
        $circles = Circle::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->values()
            ->all();

        $tags = Tag::query()
            ->orderBy('name')
            ->pluck('name')
            ->values()
            ->all();

        $headers = array_column(self::COLUMNS, 'header');
        $guidanceRow = [];

        $circleChoices = $circles !== [] ? implode(' | ', $circles) : 'No circles in database yet';
        $tagChoices = $tags !== [] ? implode(' | ', $tags) : 'No tags in database yet';

        foreach (self::COLUMNS as $col) {
            $guidanceRow[] = match ($col['key']) {
                'circle' => 'Optional — (None) or blank, or: '.$circleChoices,
                'tag' => 'Optional — (None) or blank, or: '.$tagChoices,
                default => $col['guidance'],
            };
        }

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to open memory stream for CSV template.');
        }

        try {
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers, ',', '"', '\\');
            fputcsv($stream, $guidanceRow, ',', '"', '\\');
            rewind($stream);

            $csv = stream_get_contents($stream);

            return $csv !== false ? $csv : '';
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function import(UploadedFile $file, array $options = []): array
    {
        $preparedBatch = $this->parseAndPrepareEntries($file, $options);
        $duplicateMode = $preparedBatch['duplicate_mode'];
        $entries = $preparedBatch['entries'];

        $importedCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $failedCount = 0;
        $errors = [];
        $importedContacts = [];

        foreach ($entries as $entry) {
            if (! $entry['valid']) {
                $failedCount++;
                $errors[] = [
                    'row' => $entry['row'],
                    'full_name' => $entry['full_name'],
                    'message' => $entry['error'],
                ];
                continue;
            }

            $this->persistPreparedContact(
                $entry,
                $entry['row'],
                $duplicateMode,
                $importedCount,
                $updatedCount,
                $skippedCount,
                $failedCount,
                $errors,
                $importedContacts
            );
        }

        return [
            'imported_count' => $importedCount,
            'updated_count' => $updatedCount,
            'skipped_count' => $skippedCount,
            'failed_count' => $failedCount,
            'total_rows' => count($entries),
            'errors' => $errors,
            'contacts' => $importedContacts,
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{batch_id: ?string, total_rows: int, valid_count: int, failed_count: int}
     */
    public function prepareBatch(UploadedFile $file, int $userId, array $options = []): array
    {
        $this->cleanupStaleBatches();

        $preparedBatch = $this->parseAndPrepareEntries($file, $options);
        $entries = $preparedBatch['entries'];
        $totalRows = count($entries);

        if ($totalRows === 0) {
            return [
                'batch_id' => null,
                'total_rows' => 0,
                'valid_count' => 0,
                'failed_count' => 0,
            ];
        }

        $validCount = 0;
        $failedCount = 0;
        foreach ($entries as $entry) {
            if ($entry['valid']) {
                $validCount++;
            } else {
                $failedCount++;
            }
        }

        $batchId = (string) Str::uuid();
        $encrypted = Crypt::encryptString(json_encode([
            'user_id' => $userId,
            'duplicate_mode' => $preparedBatch['duplicate_mode'],
            'entries' => $entries,
        ], JSON_THROW_ON_ERROR));

        Storage::disk('local')->put($this->batchStoragePath($batchId), $encrypted);

        return [
            'batch_id' => $batchId,
            'total_rows' => $totalRows,
            'valid_count' => $validCount,
            'failed_count' => $failedCount,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function processBatchChunk(string $batchId, int $userId, int $offset, int $limit = 10): ?array
    {
        if (! Str::isUuid($batchId)) {
            return null;
        }

        $path = $this->batchStoragePath($batchId);
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return null;
        }

        try {
            $decrypted = Crypt::decryptString($disk->get($path));
            $payload = json_decode($decrypted, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        if (! is_array($payload) || (int) ($payload['user_id'] ?? 0) !== $userId) {
            return null;
        }

        $entries = is_array($payload['entries'] ?? null) ? $payload['entries'] : [];
        $duplicateMode = (string) ($payload['duplicate_mode'] ?? 'skip');
        $totalRows = count($entries);

        $safeOffset = max(0, $offset);
        $safeLimit = max(1, min(100, $limit));
        $slice = array_slice($entries, $safeOffset, $safeLimit);

        $importedCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $failedCount = 0;
        $errors = [];
        $importedContacts = [];

        foreach ($slice as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            if (empty($entry['valid'])) {
                $failedCount++;
                $errors[] = [
                    'row' => (int) ($entry['row'] ?? 0),
                    'full_name' => $entry['full_name'] ?? null,
                    'message' => (string) ($entry['error'] ?? 'Invalid contact row.'),
                ];
                continue;
            }

            $this->persistPreparedContact(
                $entry,
                (int) ($entry['row'] ?? 0),
                $duplicateMode,
                $importedCount,
                $updatedCount,
                $skippedCount,
                $failedCount,
                $errors,
                $importedContacts
            );
        }

        $processedTotal = min($totalRows, $safeOffset + count($slice));
        $done = $processedTotal >= $totalRows;

        if ($done) {
            $disk->delete($path);
        }

        return [
            'batch_id' => $batchId,
            'offset' => $safeOffset,
            'processed_in_chunk' => count($slice),
            'processed_total' => $processedTotal,
            'total_rows' => $totalRows,
            'imported_count' => $importedCount,
            'updated_count' => $updatedCount,
            'skipped_count' => $skippedCount,
            'failed_count' => $failedCount,
            'errors' => $errors,
            'done' => $done,
        ];
    }

    public function cancelBatch(string $batchId, int $userId): bool
    {
        if (! Str::isUuid($batchId)) {
            return false;
        }

        $path = $this->batchStoragePath($batchId);
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return false;
        }

        try {
            $decrypted = Crypt::decryptString($disk->get($path));
            $payload = json_decode($decrypted, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return false;
        }

        if (! is_array($payload) || (int) ($payload['user_id'] ?? 0) !== $userId) {
            return false;
        }

        return $disk->delete($path);
    }

    private function batchStoragePath(string $batchId): string
    {
        return 'imports/'.$batchId.'.enc';
    }

    private function cleanupStaleBatches(): void
    {
        try {
            $disk = Storage::disk('local');
            if (! $disk->exists('imports')) {
                return;
            }

            $cutoff = time() - 7200;
            foreach ($disk->files('imports') as $path) {
                if (str_ends_with($path, '.enc') && $disk->lastModified($path) < $cutoff) {
                    $disk->delete($path);
                }
            }
        } catch (\Throwable) {
            // Best-effort cleanup
        }
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{duplicate_mode: string, entries: list<array<string, mixed>>}
     */
    private function parseAndPrepareEntries(UploadedFile $file, array $options): array
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if ($extension === '') {
            $mime = strtolower((string) $file->getMimeType());
            $extension = match (true) {
                str_contains($mime, 'spreadsheetml') || str_contains($mime, 'zip') => 'xlsx',
                str_contains($mime, 'vcard') => 'vcf',
                default => 'csv',
            };
        }

        $normalizedOptions = $this->normalizeImportOptions($options);
        [$circlesByLookup, $tagsByLookup] = $this->loadLookupCatalogs();
        $entries = [];

        if ($extension === 'vcf') {
            $realPath = $file->getRealPath();
            if ($realPath === false) {
                throw new RuntimeException('Unable to read the uploaded .vcf file.');
            }

            $cards = $this->parseVcfFile($realPath);
            $totalCards = 0;

            foreach ($cards as $index => $card) {
                $cardNumber = $index + 1;

                $prepared = $this->normalizeVcfCard(
                    $card,
                    $cardNumber,
                    $circlesByLookup,
                    $tagsByLookup,
                    $normalizedOptions['default_circle_id'],
                    $normalizedOptions['default_tag_id']
                );

                if (! empty($prepared['skip_blank'])) {
                    continue;
                }

                $totalCards++;

                if ($totalCards > self::MAX_ROWS) {
                    $entries[] = [
                        'valid' => false,
                        'row' => $cardNumber,
                        'full_name' => null,
                        'error' => 'Maximum batch size of '.self::MAX_ROWS.' contacts per file exceeded.',
                    ];
                    break;
                }

                if ($prepared['error'] !== null) {
                    $entries[] = [
                        'valid' => false,
                        'row' => $cardNumber,
                        'full_name' => $prepared['full_name'],
                        'error' => $prepared['error'],
                    ];
                    continue;
                }

                $entries[] = [
                    'valid' => true,
                    'row' => $cardNumber,
                    'full_name' => $prepared['full_name'],
                    'primary_email' => $prepared['primary_email'],
                    'create_payload' => $prepared['create_payload'],
                    'update_payload' => $prepared['update_payload'],
                ];
            }

            return [
                'duplicate_mode' => $normalizedOptions['duplicate_mode'],
                'entries' => $entries,
            ];
        }

        $rawRows = match ($extension) {
            'xlsx' => $this->parseXlsx($file->getRealPath()),
            'csv' => $this->parseCsv($file->getRealPath()),
            default => throw new RuntimeException('Unsupported file format. Please upload an .xlsx, .csv, or .vcf file.'),
        };

        $headerInfo = $this->extractHeaderMap($rawRows);
        $headerRowNumber = $headerInfo['header_row'];
        $columnMap = $headerInfo['map'];
        $totalDataRows = 0;

        foreach ($rawRows as $rowNumber => $cells) {
            if ($rowNumber <= $headerRowNumber) {
                continue;
            }

            $record = $this->mapCellsToRecord($cells, $columnMap);
            if ($this->isBlankRecord($record) || $this->isTemplateGuidanceRow($record)) {
                continue;
            }

            $totalDataRows++;
            if ($totalDataRows > self::MAX_ROWS) {
                $entries[] = [
                    'valid' => false,
                    'row' => $rowNumber,
                    'full_name' => $record['full_name'] ?: null,
                    'error' => 'Maximum batch size of '.self::MAX_ROWS.' contacts per file exceeded.',
                ];
                break;
            }

            $prepared = $this->validateAndNormalizeRow(
                $record,
                $rowNumber,
                $circlesByLookup,
                $tagsByLookup,
                $normalizedOptions['default_circle_id'],
                $normalizedOptions['default_tag_id']
            );

            if ($prepared['error'] !== null) {
                $entries[] = [
                    'valid' => false,
                    'row' => $rowNumber,
                    'full_name' => $record['full_name'] ?: null,
                    'error' => $prepared['error'],
                ];
                continue;
            }

            $entries[] = [
                'valid' => true,
                'row' => $rowNumber,
                'full_name' => $prepared['create_payload']['full_name'],
                'primary_email' => $prepared['primary_email'],
                'create_payload' => $prepared['create_payload'],
                'update_payload' => $prepared['update_payload'],
            ];
        }

        return [
            'duplicate_mode' => $normalizedOptions['duplicate_mode'],
            'entries' => $entries,
        ];
    }

    /**
     * @param  list<string>  $circles
     * @param  list<string>  $tags
     */
    private function buildContactsSheetXml(array $circles, array $tags): string
    {
        $circleLastRow = 2 + count($circles);
        $tagLastRow = 2 + count($tags);

        $colsXml = '';
        foreach (self::COLUMNS as $idx => $col) {
            $colNum = $idx + 1;
            $styleAttr = $col['key'] === 'phone_number' ? ' style="5"' : '';
            $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$col['width'].'" customWidth="1"'.$styleAttr.'/>';
        }

        // Row 1: Column Headers
        $row1Cells = '';
        foreach (self::COLUMNS as $idx => $col) {
            $ref = $this->columnIndexToLetter($idx).'1';
            $style = $col['required'] ? '2' : '1';
            $row1Cells .= $this->inlineStringCellXml($ref, $col['header'], $style);
        }

        // Row 2: Guidance row
        $row2Cells = '';
        foreach (self::COLUMNS as $idx => $col) {
            $ref = $this->columnIndexToLetter($idx).'2';
            $row2Cells .= $this->inlineStringCellXml($ref, $col['guidance'], '3');
        }

        $maxRow = self::VALIDATION_ROWS + 2;

        $validations = [
            [
                'sqref' => 'C3:C'.$maxRow,
                'formula' => 'Options!$A$2:$A$'.$circleLastRow,
                'title' => 'Circle Selection',
                'prompt' => 'Select a Circle from the list or choose (None) / leave blank. Separate multiple with commas.',
            ],
            [
                'sqref' => 'D3:D'.$maxRow,
                'formula' => 'Options!$B$2:$B$'.$tagLastRow,
                'title' => 'Tag Selection',
                'prompt' => 'Select a Tag from the list or choose (None) / leave blank. Separate multiple with commas.',
            ],
            [
                'sqref' => 'F3:F'.$maxRow,
                'formula' => 'Options!$C$2:$C$6',
                'title' => 'Phone Type',
                'prompt' => 'Choose Mobile, WhatsApp, Work, Home, or Other.',
            ],
            [
                'sqref' => 'H3:H'.$maxRow,
                'formula' => 'Options!$D$2:$D$4',
                'title' => 'Email Type',
                'prompt' => 'Choose Personal, Work, or Other.',
            ],
            [
                'sqref' => 'K3:K'.$maxRow,
                'formula' => 'Options!$E$2:$E$6',
                'title' => 'Gender',
                'prompt' => 'Select a gender option or (None).',
            ],
            [
                'sqref' => 'V3:V'.$maxRow,
                'formula' => 'Options!$F$2:$F$3',
                'title' => 'Favorite',
                'prompt' => 'Select Yes or No.',
            ],
        ];

        $dvXml = '<dataValidations count="'.count($validations).'">';
        foreach ($validations as $dv) {
            $dvXml .= '<dataValidation type="list" allowBlank="1" showInputMessage="1" showErrorMessage="0"'
                .' promptTitle="'.$this->escapeXml($dv['title']).'"'
                .' prompt="'.$this->escapeXml($dv['prompt']).'"'
                .' sqref="'.$dv['sqref'].'">'
                .'<formula1>'.$this->escapeXml($dv['formula']).'</formula1>'
                .'</dataValidation>';
        }
        $dvXml .= '</dataValidations>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetViews><sheetView tabSelected="1" workbookViewId="0">'
            .'<pane ySplit="2" topLeftCell="A3" activePane="bottomLeft" state="frozen"/>'
            .'</sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="20"/>'
            .'<cols>'.$colsXml.'</cols>'
            .'<sheetData>'
            .'<row r="1" ht="26" customHeight="1">'.$row1Cells.'</row>'
            .'<row r="2" ht="22" customHeight="1">'.$row2Cells.'</row>'
            .'</sheetData>'
            .$dvXml
            .'</worksheet>';
    }

    /**
     * @param  list<string>  $circles
     * @param  list<string>  $tags
     */
    private function buildOptionsSheetXml(array $circles, array $tags): string
    {
        $columns = [
            0 => array_merge(['Available Circles', '(None)'], $circles),
            1 => array_merge(['Available Tags', '(None)'], $tags),
            2 => ['Phone Types', 'Mobile', 'WhatsApp', 'Work', 'Home', 'Other'],
            3 => ['Email Types', 'Personal', 'Work', 'Other'],
            4 => ['Gender', '(None)', 'Female', 'Male', 'Non-binary', 'Prefer not to say'],
            5 => ['Favorite', 'No', 'Yes'],
        ];

        $maxRows = max(array_map('count', $columns));

        $rowsXml = '';
        for ($r = 0; $r < $maxRows; $r++) {
            $rowNum = $r + 1;
            $cellsXml = '';
            $style = $r === 0 ? '4' : '0';
            foreach ($columns as $colIdx => $values) {
                if (array_key_exists($r, $values)) {
                    $ref = $this->columnIndexToLetter($colIdx).$rowNum;
                    $cellsXml .= $this->inlineStringCellXml($ref, $values[$r], $style);
                }
            }
            $rowsXml .= '<row r="'.$rowNum.'">'.$cellsXml.'</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="20"/>'
            .'<cols>'
            .'<col min="1" max="1" width="26" customWidth="1"/>'
            .'<col min="2" max="2" width="26" customWidth="1"/>'
            .'<col min="3" max="6" width="20" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>'.$rowsXml.'</sheetData>'
            .'</worksheet>';
    }

    private function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function buildWorkbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'
            .'<sheet name="Contacts" sheetId="1" r:id="rId1"/>'
            .'<sheet name="Options" sheetId="2" r:id="rId2"/>'
            .'</sheets>'
            .'</workbook>';
    }

    private function buildWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="5">'
            .'<font><sz val="11"/><color rgb="FF0B130F"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFB4F105"/><name val="Calibri"/></font>'
            .'<font><i/><sz val="9"/><color rgb="FF5A6D64"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FF072F1F"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="5">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF072F1F"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF0F5F2"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE6F4EA"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color rgb="FFD1DDD6"/></bottom><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="6">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    private function inlineStringCellXml(string $ref, string $value, string $styleIndex): string
    {
        $escaped = $this->escapeXml($value);

        return '<c r="'.$ref.'" t="inlineStr" s="'.$styleIndex.'"><is><t xml:space="preserve">'.$escaped.'</t></is></c>';
    }

    private function escapeXml(string $value): string
    {
        $cleaned = preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]+/u', '', $value);

        return htmlspecialchars((string) $cleaned, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function columnIndexToLetter(int $index): string
    {
        $letter = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $num = intdiv($num - 1, 26);
        }

        return $letter;
    }

    private function columnLetterToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $len = strlen($letters);
        $index = 0;
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseXlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to read .xlsx files.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Unable to open the uploaded .xlsx file. Please verify it is a valid Excel workbook.');
        }

        try {
            $sharedStrings = $this->readXlsxSharedStrings($zip);
            $sheetPath = $this->resolveFirstWorksheetPath($zip);
            $sheetXmlStr = $this->readZipEntry($zip, $sheetPath);
            if ($sheetXmlStr === null) {
                throw new RuntimeException('Unable to locate the Contacts worksheet inside the uploaded .xlsx file.');
            }

            $sheetXml = $this->loadSafeXml($sheetXmlStr);
            $rows = [];
            $fallbackRow = 0;

            if (! isset($sheetXml->sheetData->row)) {
                return [];
            }

            foreach ($sheetXml->sheetData->row as $rowNode) {
                $rowAttr = (string) ($rowNode['r'] ?? '');
                $rowNum = $rowAttr !== '' && is_numeric($rowAttr) ? (int) $rowAttr : ($fallbackRow + 1);
                $fallbackRow = $rowNum;

                $rowCells = [];
                $fallbackCol = 0;

                foreach ($rowNode->c as $cellNode) {
                    $ref = (string) ($cellNode['r'] ?? '');
                    if ($ref !== '' && preg_match('/^([A-Za-z]+)\d+$/', $ref, $matches) === 1) {
                        $colIdx = $this->columnLetterToIndex($matches[1]);
                    } else {
                        $colIdx = $fallbackCol;
                    }
                    $fallbackCol = $colIdx + 1;

                    $type = (string) ($cellNode['t'] ?? '');
                    $value = $this->extractXlsxCellValue($cellNode, $type, $sharedStrings);
                    $rowCells[$colIdx] = trim($value);
                }

                if ($rowCells !== []) {
                    $maxCol = max(array_keys($rowCells));
                    $denseRow = [];
                    for ($i = 0; $i <= $maxCol; $i++) {
                        $denseRow[$i] = $rowCells[$i] ?? '';
                    }
                    $rows[$rowNum] = $denseRow;
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * @return list<string>
     */
    private function readXlsxSharedStrings(ZipArchive $zip): array
    {
        $xmlStr = $this->readZipEntry($zip, 'xl/sharedStrings.xml');
        if ($xmlStr === null) {
            return [];
        }

        $xml = $this->loadSafeXml($xmlStr);
        $strings = [];

        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
                continue;
            }
            $combined = '';
            foreach ($si->r as $run) {
                if (isset($run->t)) {
                    $combined .= (string) $run->t;
                }
            }
            $strings[] = $combined;
        }

        return $strings;
    }

    private function resolveFirstWorksheetPath(ZipArchive $zip): string
    {
        $fallback = 'xl/worksheets/sheet1.xml';
        $workbookStr = $this->readZipEntry($zip, 'xl/workbook.xml');
        $relsStr = $this->readZipEntry($zip, 'xl/_rels/workbook.xml.rels');

        if ($workbookStr === null || $relsStr === null) {
            return $fallback;
        }

        $workbookXml = $this->loadSafeXml($workbookStr);
        $relsXml = $this->loadSafeXml($relsStr);

        $firstSheet = $workbookXml->sheets->sheet[0] ?? null;
        if ($firstSheet === null) {
            return $fallback;
        }

        $rAttrs = $firstSheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $targetRelId = (string) ($rAttrs['id'] ?? '');
        if ($targetRelId === '') {
            return $fallback;
        }

        foreach ($relsXml->Relationship as $rel) {
            if ((string) ($rel['Id'] ?? '') === $targetRelId) {
                $target = ltrim((string) ($rel['Target'] ?? ''), '/');
                if ($target === '') {
                    return $fallback;
                }
                if (! str_starts_with($target, 'xl/')) {
                    $target = 'xl/'.ltrim($target, './');
                }

                return $target;
            }
        }

        return $fallback;
    }

    /**
     * @param  list<string>  $sharedStrings
     */
    private function extractXlsxCellValue(SimpleXMLElement $cellNode, string $type, array $sharedStrings): string
    {
        if ($type === 'inlineStr') {
            if (isset($cellNode->is->t)) {
                return (string) $cellNode->is->t;
            }
            $combined = '';
            if (isset($cellNode->is->r)) {
                foreach ($cellNode->is->r as $run) {
                    if (isset($run->t)) {
                        $combined .= (string) $run->t;
                    }
                }
            }

            return $combined;
        }

        $rawVal = isset($cellNode->v) ? (string) $cellNode->v : '';

        if ($type === 's') {
            $idx = is_numeric($rawVal) ? (int) $rawVal : -1;

            return $sharedStrings[$idx] ?? '';
        }

        if ($type === 'b') {
            return ($rawVal === '1' || strtolower($rawVal) === 'true') ? 'Yes' : 'No';
        }

        if ($type === 'e') {
            return '';
        }

        return $rawVal;
    }

    private function readZipEntry(ZipArchive $zip, string $entryName): ?string
    {
        $index = $zip->locateName($entryName, ZipArchive::FL_NOCASE);
        if ($index === false) {
            return null;
        }

        $stat = $zip->statIndex($index);
        if (is_array($stat) && ($stat['size'] ?? 0) > self::MAX_XML_ENTRY_BYTES) {
            throw new RuntimeException('Uploaded Excel workbook exceeds maximum allowed uncompressed XML size.');
        }

        $contents = $zip->getFromIndex($index);

        return $contents !== false ? $contents : null;
    }

    private function loadSafeXml(string $xmlContent): SimpleXMLElement
    {
        $prev = libxml_use_internal_errors(true);
        try {
            $element = simplexml_load_string($xmlContent, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
            if ($element === false) {
                throw new RuntimeException('Unable to parse spreadsheet XML structure.');
            }

            return $element;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseCsv(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException('Unable to read the uploaded CSV file.');
        }

        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        $delimiter = $this->detectCsvDelimiter($raw);

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to process the uploaded CSV stream.');
        }

        try {
            fwrite($stream, $raw);
            rewind($stream);

            $rows = [];
            $rowNumber = 0;
            while (($cells = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
                $rowNumber++;
                if ($cells === [null]) {
                    continue;
                }
                $rows[$rowNumber] = array_map(static fn ($cell): string => trim((string) $cell), $cells);
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private function detectCsvDelimiter(string $csvContent): string
    {
        $firstLine = '';
        foreach (explode("\n", $csvContent) as $line) {
            if (trim($line) !== '') {
                $firstLine = $line;
                break;
            }
        }

        $commaCount = substr_count($firstLine, ',');
        $semiCount = substr_count($firstLine, ';');

        return $semiCount > $commaCount ? ';' : ',';
    }

    /**
     * @param  array<int, array<int, string>>  $rawRows
     * @return array{header_row: int, map: array<int, string>}
     */
    private function extractHeaderMap(array $rawRows): array
    {
        foreach ($rawRows as $rowNumber => $cells) {
            $nonEmpty = array_filter($cells, static fn (string $v): bool => trim($v) !== '');
            if ($nonEmpty === []) {
                continue;
            }

            $map = [];
            foreach ($cells as $colIdx => $cellValue) {
                $normalized = $this->normalizeHeader($cellValue);
                if ($normalized !== '' && isset(self::HEADER_ALIASES[$normalized])) {
                    $map[$colIdx] = self::HEADER_ALIASES[$normalized];
                }
            }

            return [
                'header_row' => (int) $rowNumber,
                'map' => $map,
            ];
        }

        return [
            'header_row' => 0,
            'map' => [],
        ];
    }

    private function normalizeHeader(string $header): string
    {
        $clean = mb_strtolower(trim($header));
        $clean = str_replace(['*', '(required)', 'required'], '', $clean);
        $clean = preg_replace('/[^a-z0-9]+/', '_', $clean) ?? '';

        return trim($clean, '_');
    }

    /**
     * @param  array<int, string>  $cells
     * @param  array<int, string>  $columnMap
     * @return array<string, string>
     */
    private function mapCellsToRecord(array $cells, array $columnMap): array
    {
        $record = [];
        foreach (self::COLUMNS as $col) {
            $record[$col['key']] = '';
        }
        $record['first_name'] = '';
        $record['last_name'] = '';

        foreach ($columnMap as $colIdx => $key) {
            if (array_key_exists($colIdx, $cells)) {
                $val = trim($cells[$colIdx]);
                if ($record[$key] === '' && $val !== '') {
                    $record[$key] = $val;
                }
            }
        }

        if ($record['full_name'] === '' && ($record['first_name'] !== '' || $record['last_name'] !== '')) {
            $record['full_name'] = trim($record['first_name'].' '.$record['last_name']);
        }

        return $record;
    }

    /**
     * @param  array<string, string>  $record
     */
    private function isBlankRecord(array $record): bool
    {
        foreach ($record as $key => $value) {
            if ($key === 'first_name' || $key === 'last_name') {
                continue;
            }
            $trimmed = trim($value);
            if ($trimmed !== '' && ! $this->isExplicitNone($trimmed)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, string>  $record
     */
    private function isTemplateGuidanceRow(array $record): bool
    {
        $fullName = mb_strtolower(trim($record['full_name'] ?? ''));

        return str_starts_with($fullName, 'required —')
            || str_starts_with($fullName, 'required -')
            || $fullName === 'required';
    }

    private function isExplicitNone(string $value): bool
    {
        $normalized = mb_strtolower(trim($value));

        return in_array($normalized, ['(none)', 'none', 'n/a', '-'], true);
    }

    /**
     * @param  array<string, string>  $record
     * @param  array<string, Circle>  $circlesByLookup
     * @param  array<string, Tag>  $tagsByLookup
     * @return array{error: ?string, primary_email: ?string, create_payload: array<string, mixed>, update_payload: array<string, mixed>}
     */
    private function validateAndNormalizeRow(
        array $record,
        int $rowNumber,
        array $circlesByLookup,
        array $tagsByLookup,
        ?int $defaultCircleId,
        ?int $defaultTagId
    ): array {
        $fullName = trim($record['full_name']);
        if ($fullName === '') {
            return [
                'error' => "Row {$rowNumber}: Full Name is required.",
                'primary_email' => null,
                'create_payload' => [],
                'update_payload' => [],
            ];
        }

        if (mb_strlen($fullName) > 150) {
            return [
                'error' => "Row {$rowNumber}: Full Name must not exceed 150 characters.",
                'primary_email' => null,
                'create_payload' => [],
                'update_payload' => [],
            ];
        }

        $birthday = $this->parseDateField($record['birthday'], 'Birthday', $rowNumber);
        if ($birthday['error'] !== null) {
            return ['error' => $birthday['error'], 'primary_email' => null, 'create_payload' => [], 'update_payload' => []];
        }

        $anniversary = $this->parseDateField($record['anniversary'], 'Anniversary', $rowNumber);
        if ($anniversary['error'] !== null) {
            return ['error' => $anniversary['error'], 'primary_email' => null, 'create_payload' => [], 'update_payload' => []];
        }

        $emailAddress = trim($record['email_address']);
        if ($emailAddress !== '' && ! $this->isExplicitNone($emailAddress)) {
            $emailAddress = mb_strtolower($emailAddress);
            if (filter_var($emailAddress, FILTER_VALIDATE_EMAIL) === false) {
                return [
                    'error' => "Row {$rowNumber}: Email Address \"{$record['email_address']}\" is not valid.",
                    'primary_email' => null,
                    'create_payload' => [],
                    'update_payload' => [],
                ];
            }
        } else {
            $emailAddress = '';
        }

        $linkedinUrl = trim($record['linkedin_url']);
        if ($linkedinUrl !== '' && $this->hasDangerousScheme($linkedinUrl)) {
            return [
                'error' => "Row {$rowNumber}: LinkedIn URL uses an unsupported URI scheme.",
                'primary_email' => null,
                'create_payload' => [],
                'update_payload' => [],
            ];
        }

        $websiteUrl = trim($record['website_url']);
        if ($websiteUrl !== '' && $this->hasDangerousScheme($websiteUrl)) {
            return [
                'error' => "Row {$rowNumber}: Website URL uses an unsupported URI scheme.",
                'primary_email' => null,
                'create_payload' => [],
                'update_payload' => [],
            ];
        }

        $cadenceDays = null;
        $rawCadence = trim($record['cadence_days']);
        if ($rawCadence !== '' && ! $this->isExplicitNone($rawCadence)) {
            if (! ctype_digit($rawCadence) || (int) $rawCadence < 1 || (int) $rawCadence > 3650) {
                return [
                    'error' => "Row {$rowNumber}: Cadence Days must be a whole number between 1 and 3650.",
                    'primary_email' => null,
                    'create_payload' => [],
                    'update_payload' => [],
                ];
            }
            $cadenceDays = (int) $rawCadence;
        }

        // Resolve Circles
        $rawCircle = trim($record['circle']);
        $circleMode = 'blank';
        $circleIds = [];

        if ($this->isExplicitNone($rawCircle)) {
            $circleMode = 'explicit_none';
        } elseif ($rawCircle !== '') {
            $circleMode = 'values';
            foreach ($this->splitMultiValue($rawCircle) as $token) {
                if ($this->isExplicitNone($token)) {
                    continue;
                }
                $match = $circlesByLookup[mb_strtolower($token)] ?? null;
                if ($match === null) {
                    return [
                        'error' => "Row {$rowNumber}: Circle \"{$token}\" was not found.",
                        'primary_email' => null,
                        'create_payload' => [],
                        'update_payload' => [],
                    ];
                }
                $circleIds[] = $match->id;
            }
            $circleIds = array_values(array_unique($circleIds));
        } elseif ($defaultCircleId !== null) {
            $circleIds = [$defaultCircleId];
        }

        // Resolve Tags
        $rawTag = trim($record['tag']);
        $tagMode = 'blank';
        $tagIds = [];
        $newTagNames = [];

        if ($this->isExplicitNone($rawTag)) {
            $tagMode = 'explicit_none';
        } elseif ($rawTag !== '') {
            $tagMode = 'values';
            foreach ($this->splitMultiValue($rawTag) as $token) {
                if ($this->isExplicitNone($token)) {
                    continue;
                }
                $match = $tagsByLookup[mb_strtolower($token)] ?? null;
                if ($match !== null) {
                    $tagIds[] = $match->id;
                } else {
                    $newTagNames[] = mb_substr($token, 0, 80);
                }
            }
            $tagIds = array_values(array_unique($tagIds));
            $newTagNames = array_values(array_unique($newTagNames));
        } elseif ($defaultTagId !== null) {
            $tagIds = [$defaultTagId];
        }

        $nickname = $this->cleanOptionalText($record['nickname'], 100);
        $gender = $this->cleanOptionalText($record['gender'], 40);
        $company = $this->cleanOptionalText($record['company'], 150);
        $jobTitle = $this->cleanOptionalText($record['job_title'], 150);
        $bio = $this->cleanOptionalText($record['bio'], 5000);

        $phoneNumber = trim($record['phone_number']);
        if ($this->isExplicitNone($phoneNumber)) {
            $phoneNumber = '';
        }
        $phoneType = $this->cleanOptionalText($record['phone_type'], 30) ?? 'Mobile';
        $emailType = $this->cleanOptionalText($record['email_type'], 30) ?? 'Personal';

        $street = $this->cleanOptionalText($record['street'], 255);
        $city = $this->cleanOptionalText($record['city'], 120);
        $state = $this->cleanOptionalText($record['state'], 120);
        $country = $this->cleanOptionalText($record['country'], 120);
        $postalCode = $this->cleanOptionalText($record['postal_code'], 40);

        $hasAddress = $street !== null || $city !== null || $state !== null || $country !== null || $postalCode !== null;

        $socials = [];
        if ($linkedinUrl !== '' && ! $this->isExplicitNone($linkedinUrl)) {
            $socials['linkedin'] = $linkedinUrl;
        }
        if ($websiteUrl !== '' && ! $this->isExplicitNone($websiteUrl)) {
            $socials['website'] = $websiteUrl;
        }

        $isFavorite = $this->parseBooleanField($record['is_favorite']);

        $createPayload = [
            'full_name' => $fullName,
            'nickname' => $nickname,
            'gender' => $gender,
            'company' => $company,
            'job_title' => $jobTitle,
            'birthday' => $birthday['value'],
            'anniversary' => $anniversary['value'],
            'bio' => $bio,
            'cadence_enabled' => true,
            'cadence_mode' => $cadenceDays !== null ? 'custom' : 'circle_default',
            'cadence_days' => $cadenceDays,
            'is_favorite' => $isFavorite,
            'circle_ids' => $circleIds,
            'tag_ids' => $tagIds,
            'tags' => $newTagNames,
        ];

        if ($phoneNumber !== '') {
            $createPayload['phones'] = [[
                'type' => $phoneType,
                'number' => mb_substr($phoneNumber, 0, 50),
                'is_primary' => true,
            ]];
        }

        if ($emailAddress !== '') {
            $createPayload['emails'] = [[
                'type' => $emailType,
                'address' => $emailAddress,
                'is_primary' => true,
            ]];
        }

        if ($hasAddress) {
            $createPayload['addresses'] = [[
                'label' => 'Home',
                'street' => $street,
                'city' => $city,
                'state' => $state,
                'country' => $country,
                'postal_code' => $postalCode,
            ]];
        }

        if ($socials !== []) {
            $createPayload['socials'] = $socials;
        }

        // Build non-destructive update payload for duplicate_mode=update
        $updatePayload = ['full_name' => $fullName];
        foreach ([
            'nickname' => $nickname,
            'gender' => $gender,
            'company' => $company,
            'job_title' => $jobTitle,
            'birthday' => $birthday['value'],
            'anniversary' => $anniversary['value'],
            'bio' => $bio,
        ] as $field => $val) {
            if ($val !== null) {
                $updatePayload[$field] = $val;
            }
        }

        if ($cadenceDays !== null) {
            $updatePayload['cadence_enabled'] = true;
            $updatePayload['cadence_mode'] = 'custom';
            $updatePayload['cadence_days'] = $cadenceDays;
        }

        if (trim($record['is_favorite']) !== '' && ! $this->isExplicitNone($record['is_favorite'])) {
            $updatePayload['is_favorite'] = $isFavorite;
        }

        if ($phoneNumber !== '') {
            $updatePayload['phones'] = $createPayload['phones'];
        }
        if ($emailAddress !== '') {
            $updatePayload['emails'] = $createPayload['emails'];
        }
        if ($hasAddress) {
            $updatePayload['addresses'] = $createPayload['addresses'];
        }
        if ($socials !== []) {
            $updatePayload['socials'] = $socials;
        }

        if ($circleMode === 'explicit_none') {
            $updatePayload['circle_ids'] = [];
        } elseif ($circleIds !== []) {
            $updatePayload['circle_ids'] = $circleIds;
        }

        if ($tagMode === 'explicit_none') {
            $updatePayload['tag_ids'] = [];
            $updatePayload['tags'] = [];
        } elseif ($tagIds !== [] || $newTagNames !== []) {
            $updatePayload['tag_ids'] = $tagIds;
            $updatePayload['tags'] = $newTagNames;
        }

        return [
            'error' => null,
            'primary_email' => $emailAddress !== '' ? $emailAddress : null,
            'create_payload' => $createPayload,
            'update_payload' => $updatePayload,
        ];
    }

    /**
     * @return list<string>
     */
    private function splitMultiValue(string $raw): array
    {
        $parts = preg_split('/[,;]+/', $raw) ?: [];

        return array_values(array_filter(
            array_map(static fn (string $part): string => trim($part), $parts),
            static fn (string $part): bool => $part !== ''
        ));
    }

    private function cleanOptionalText(string $value, int $maxLength): ?string
    {
        $trimmed = trim($value);
        if ($trimmed === '' || $this->isExplicitNone($trimmed)) {
            return null;
        }

        return mb_substr($trimmed, 0, $maxLength);
    }

    /**
     * @return array{value: ?string, error: ?string}
     */
    private function parseDateField(string $raw, string $label, int $rowNumber): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || $this->isExplicitNone($trimmed)) {
            return ['value' => null, 'error' => null];
        }

        // Excel serial date (days since 1899-12-30)
        if (is_numeric($trimmed)) {
            $serial = (int) floor((float) $trimmed);
            if ($serial >= 1 && $serial <= 100000) {
                $date = CarbonImmutable::create(1899, 12, 30, 0, 0, 0, 'UTC')->addDays($serial);

                return ['value' => $date->format('Y-m-d'), 'error' => null];
            }
        }

        foreach (['Y-m-d', 'Y/m/d'] as $format) {
            try {
                $parsed = CarbonImmutable::createFromFormat('!'.$format, $trimmed);
                if ($parsed !== false && $parsed->format($format) === $trimmed) {
                    return ['value' => $parsed->format('Y-m-d'), 'error' => null];
                }
            } catch (\Throwable) {
                // Fall through to error
            }
        }

        return [
            'value' => null,
            'error' => "Row {$rowNumber}: {$label} must be in YYYY-MM-DD format.",
        ];
    }

    private function parseBooleanField(string $raw): bool
    {
        $normalized = mb_strtolower(trim($raw));

        return in_array($normalized, ['yes', 'true', '1', 'y'], true);
    }

    private function hasDangerousScheme(string $url): bool
    {
        return preg_match('/^\s*(javascript|data|vbscript):/i', $url) === 1;
    }

    private function findDuplicateContact(string $fullName, ?string $email): ?Contact
    {
        if ($email !== null && $email !== '') {
            $byEmail = Contact::query()
                ->whereHas('emails', static fn ($q) => $q->whereRaw('LOWER(address) = ?', [mb_strtolower($email)]))
                ->first();

            if ($byEmail !== null) {
                return $byEmail;
            }
        }

        return Contact::query()
            ->whereRaw('LOWER(full_name) = ?', [mb_strtolower($fullName)])
            ->first();
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{default_circle_id: ?int, default_tag_id: ?int, duplicate_mode: string}
     */
    private function normalizeImportOptions(array $options): array
    {
        return [
            'default_circle_id' => isset($options['default_circle_id']) && $options['default_circle_id'] !== ''
                ? (int) $options['default_circle_id']
                : null,
            'default_tag_id' => isset($options['default_tag_id']) && $options['default_tag_id'] !== ''
                ? (int) $options['default_tag_id']
                : null,
            'duplicate_mode' => in_array($options['duplicate_mode'] ?? 'skip', ['skip', 'allow', 'update'], true)
                ? (string) $options['duplicate_mode']
                : 'skip',
        ];
    }

    /**
     * @return array{0: array<string, Circle>, 1: array<string, Tag>}
     */
    private function loadLookupCatalogs(): array
    {
        $circlesByLookup = [];
        foreach (Circle::query()->get() as $circle) {
            $circlesByLookup[mb_strtolower(trim($circle->name))] = $circle;
            $circlesByLookup[mb_strtolower(trim($circle->slug))] = $circle;
        }

        $tagsByLookup = [];
        foreach (Tag::query()->get() as $tag) {
            $tagsByLookup[mb_strtolower(trim($tag->name))] = $tag;
            $tagsByLookup[mb_strtolower(trim($tag->slug))] = $tag;
        }

        return [$circlesByLookup, $tagsByLookup];
    }

    /**
     * @param  array{primary_email: ?string, create_payload: array<string, mixed>, update_payload: array<string, mixed>}  $prepared
     * @param  list<array{row: int, full_name: ?string, message: string}>  $errors
     * @param  list<array<string, mixed>>  $importedContacts
     */
    private function persistPreparedContact(
        array $prepared,
        int $rowOrCardNumber,
        string $duplicateMode,
        int &$importedCount,
        int &$updatedCount,
        int &$skippedCount,
        int &$failedCount,
        array &$errors,
        array &$importedContacts
    ): void {
        $createPayload = $prepared['create_payload'];
        $updatePayload = $prepared['update_payload'];

        $existing = $this->findDuplicateContact(
            $createPayload['full_name'],
            $prepared['primary_email']
        );

        if ($existing !== null) {
            if ($duplicateMode === 'skip') {
                $skippedCount++;

                return;
            }

            if ($duplicateMode === 'update') {
                try {
                    $updated = $this->contactService->update($existing, $updatePayload);
                    $updatedCount++;
                    $importedContacts[] = $updated->toApiArray();
                } catch (\Throwable $e) {
                    $failedCount++;
                    $errors[] = [
                        'row' => $rowOrCardNumber,
                        'full_name' => $createPayload['full_name'],
                        'message' => 'Failed to update existing contact: '.$e->getMessage(),
                    ];
                }

                return;
            }
        }

        try {
            $created = DB::transaction(fn (): Contact => $this->contactService->create($createPayload));
            $importedCount++;
            $importedContacts[] = $created->toApiArray();
        } catch (\Throwable $e) {
            $failedCount++;
            $errors[] = [
                'row' => $rowOrCardNumber,
                'full_name' => $createPayload['full_name'],
                'message' => 'Failed to import contact: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Stream a .vcf file line-by-line without buffering binary blobs or hitting PCRE backtrack limits.
     *
     * @return list<array{properties: list<array{group: string, name: string, types: list<string>, is_pref: bool, raw: string}>, group_labels: array<string, string>}>
     */
    private function parseVcfFile(string $filePath): array
    {
        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to read the uploaded .vcf file.');
        }

        $cards = [];
        $inCard = false;
        $currentLines = [];
        $skipBinaryContinuation = false;
        $buffer = '';
        $isFirstChunk = true;

        $flushCard = function () use (&$cards, &$inCard, &$currentLines, &$skipBinaryContinuation): void {
            if (! $inCard) {
                return;
            }

            $lines = $this->unfoldVcfLines($currentLines);
            $properties = [];
            $groupLabels = [];

            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }

                $parsed = $this->parseVcfPropertyLine($trimmed);
                if ($parsed === null) {
                    continue;
                }

                if ($parsed['name'] === 'VERSION') {
                    continue;
                }

                if (in_array($parsed['name'], ['PHOTO', 'SOUND', 'KEY', 'LOGO'], true)) {
                    continue;
                }

                if ($parsed['name'] === 'X-ABLABEL' && $parsed['group'] !== '') {
                    $label = trim($this->unescapeVcfText($parsed['raw']));
                    $label = preg_replace('/^_\$!<(.*?)>!\$_$/', '$1', $label) ?? $label;
                    if ($label !== '') {
                        $groupLabels[$parsed['group']] = trim($label);
                    }
                    continue;
                }

                $properties[] = $parsed;
            }

            $cards[] = [
                'properties' => $properties,
                'group_labels' => $groupLabels,
            ];

            $inCard = false;
            $currentLines = [];
            $skipBinaryContinuation = false;
        };

        $processLine = function (string $line) use (
            &$inCard,
            &$currentLines,
            &$skipBinaryContinuation,
            $flushCard
        ): void {
            $upperTrimmed = strtoupper(trim($line));

            if (! $inCard) {
                if ($upperTrimmed === 'BEGIN:VCARD') {
                    $inCard = true;
                    $currentLines = [];
                    $skipBinaryContinuation = false;
                }

                return;
            }

            if ($upperTrimmed === 'END:VCARD') {
                $flushCard();

                return;
            }

            if ($upperTrimmed === 'BEGIN:VCARD') {
                $flushCard();
                $inCard = true;
                $currentLines = [];
                $skipBinaryContinuation = false;

                return;
            }

            if ($skipBinaryContinuation) {
                if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t")) {
                    return;
                }
                if (trim($line) === '') {
                    $skipBinaryContinuation = false;

                    return;
                }
                if ($this->findFirstUnquotedChar($line, ':') === null) {
                    return;
                }
                $skipBinaryContinuation = false;
            }

            $colonPos = $this->findFirstUnquotedChar($line, ':');
            if ($colonPos !== null) {
                $header = substr($line, 0, $colonPos);
                $semiPos = $this->findFirstUnquotedChar($header, ';');
                $namePart = trim($semiPos !== null ? substr($header, 0, $semiPos) : $header);
                if (str_contains($namePart, '.')) {
                    [, $namePart] = explode('.', $namePart, 2);
                    $namePart = trim($namePart);
                }
                if (in_array(strtoupper($namePart), ['PHOTO', 'SOUND', 'KEY', 'LOGO'], true)) {
                    $skipBinaryContinuation = true;

                    return;
                }
            }

            $currentLines[] = $line;
        };

        try {
            while (! feof($handle)) {
                $chunk = fread($handle, 65536);
                if ($chunk === false) {
                    throw new RuntimeException('Unable to read the uploaded .vcf file.');
                }

                if ($isFirstChunk) {
                    $isFirstChunk = false;
                    if (str_starts_with($chunk, "\xEF\xBB\xBF")) {
                        $chunk = substr($chunk, 3);
                    }
                }

                $buffer .= $chunk;

                if (! feof($handle)) {
                    $carry = '';
                    if ($buffer !== '' && str_ends_with($buffer, "\r")) {
                        $carry = "\r";
                        $buffer = substr($buffer, 0, -1);
                    }

                    $parts = explode("\n", str_replace(["\r\n", "\r"], "\n", $buffer));
                    if (count($parts) <= 1) {
                        $buffer .= $carry;
                        continue;
                    }

                    $buffer = array_pop($parts).$carry;
                    $linesToProcess = $parts;
                } else {
                    $linesToProcess = $buffer !== ''
                        ? explode("\n", str_replace(["\r\n", "\r"], "\n", $buffer))
                        : [];
                    $buffer = '';
                }

                foreach ($linesToProcess as $line) {
                    $processLine($line);
                }
            }

            if ($buffer !== '') {
                foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $buffer)) as $line) {
                    $processLine($line);
                }
            }
        } finally {
            fclose($handle);
        }

        return $cards;
    }

    /**
     * @param  list<string>  $rawLines
     * @return list<string>
     */
    private function unfoldVcfLines(array $rawLines): array
    {
        $unfolded = [];
        $inQpContinuation = false;

        foreach ($rawLines as $line) {
            if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t") && $unfolded !== []) {
                $lastIdx = count($unfolded) - 1;
                $unfolded[$lastIdx] .= substr($line, 1);
                if ($inQpContinuation) {
                    $inQpContinuation = str_ends_with($unfolded[$lastIdx], '=');
                }
                continue;
            }

            if ($inQpContinuation && $unfolded !== []) {
                $lastIdx = count($unfolded) - 1;
                $unfolded[$lastIdx] = substr($unfolded[$lastIdx], 0, -1).$line;
                $inQpContinuation = str_ends_with($line, '=');
                continue;
            }

            $unfolded[] = $line;
            $colonPos = $this->findFirstUnquotedChar($line, ':');
            $headerPart = $colonPos !== null ? strtoupper(substr($line, 0, $colonPos)) : '';
            $inQpContinuation = $headerPart !== ''
                && str_contains($headerPart, 'QUOTED-PRINTABLE')
                && str_ends_with($line, '=');
        }

        return $unfolded;
    }

    /**
     * @return array{group: string, name: string, types: list<string>, is_pref: bool, raw: string}|null
     */
    private function parseVcfPropertyLine(string $line): ?array
    {
        $colonPos = $this->findFirstUnquotedChar($line, ':');
        if ($colonPos === null) {
            return null;
        }

        $header = substr($line, 0, $colonPos);
        $rawValue = substr($line, $colonPos + 1);
        $segments = $this->splitVcfUnquoted($header, ';');

        if ($segments === []) {
            return null;
        }

        $namePart = trim(array_shift($segments));
        if ($namePart === '') {
            return null;
        }

        $group = '';
        $name = strtoupper($namePart);
        if (str_contains($namePart, '.')) {
            [$grp, $prop] = explode('.', $namePart, 2);
            $group = strtolower(trim($grp));
            $name = strtoupper(trim($prop));
        }

        $types = [];
        $isPref = false;
        $isQuotedPrintable = false;

        foreach ($segments as $param) {
            $param = trim($param);
            if ($param === '') {
                continue;
            }

            if (str_contains($param, '=')) {
                [$key, $val] = explode('=', $param, 2);
                $key = strtoupper(trim($key));
                $val = trim($val, " \t\"'");

                if ($key === 'TYPE') {
                    foreach (explode(',', $val) as $t) {
                        $t = strtoupper(trim($t));
                        if ($t === 'PREF') {
                            $isPref = true;
                        } elseif ($t !== '') {
                            $types[] = $t;
                        }
                    }
                } elseif ($key === 'ENCODING' && strtoupper($val) === 'QUOTED-PRINTABLE') {
                    $isQuotedPrintable = true;
                } elseif ($key === 'PREF') {
                    $isPref = true;
                }
            } else {
                $token = strtoupper($param);
                if ($token === 'PREF') {
                    $isPref = true;
                } elseif ($token === 'QUOTED-PRINTABLE') {
                    $isQuotedPrintable = true;
                } else {
                    $types[] = $token;
                }
            }
        }

        if ($isQuotedPrintable) {
            $rawValue = quoted_printable_decode($rawValue);
        }

        return [
            'group' => $group,
            'name' => $name,
            'types' => array_values(array_unique($types)),
            'is_pref' => $isPref,
            'raw' => $rawValue,
        ];
    }

    private function findFirstUnquotedChar(string $str, string $needle): ?int
    {
        $inQuotes = false;
        $len = strlen($str);
        for ($i = 0; $i < $len; $i++) {
            $ch = $str[$i];
            if ($ch === '"') {
                $inQuotes = ! $inQuotes;
            } elseif ($ch === $needle && ! $inQuotes) {
                return $i;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function splitVcfUnquoted(string $str, string $delimiter): array
    {
        $parts = [];
        $buf = '';
        $inQuotes = false;
        $len = strlen($str);

        for ($i = 0; $i < $len; $i++) {
            $ch = $str[$i];
            if ($ch === '"') {
                $inQuotes = ! $inQuotes;
                $buf .= $ch;
            } elseif ($ch === $delimiter && ! $inQuotes) {
                $parts[] = $buf;
                $buf = '';
            } else {
                $buf .= $ch;
            }
        }
        $parts[] = $buf;

        return $parts;
    }

    /**
     * @return list<string>
     */
    private function splitVcfEscaped(string $raw, string $delimiter = ';'): array
    {
        $parts = [];
        $buf = '';
        $len = strlen($raw);

        for ($i = 0; $i < $len; $i++) {
            $ch = $raw[$i];
            if ($ch === '\\' && $i + 1 < $len) {
                $buf .= $ch.$raw[$i + 1];
                $i++;
                continue;
            }
            if ($ch === $delimiter) {
                $parts[] = $buf;
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        $parts[] = $buf;

        return array_map(fn (string $part): string => trim($this->unescapeVcfText($part)), $parts);
    }

    private function unescapeVcfText(string $text): string
    {
        return strtr($text, [
            '\\\\' => '\\',
            '\\n' => "\n",
            '\\N' => "\n",
            '\\,' => ',',
            '\\;' => ';',
            '\\:' => ':',
        ]);
    }

    private function trimVcfString(string $value): string
    {
        $trimmed = preg_replace('/^[\s\x{00A0}\x{200B}\x{FEFF}]+|[\s\x{00A0}\x{200B}\x{FEFF}]+$/u', '', $value);

        return $trimmed !== null ? $trimmed : trim($value);
    }

    /**
     * @param  array{properties: list<array{group: string, name: string, types: list<string>, is_pref: bool, raw: string}>, group_labels: array<string, string>}  $card
     * @param  array<string, Circle>  $circlesByLookup
     * @param  array<string, Tag>  $tagsByLookup
     * @return array{skip_blank?: bool, error: ?string, full_name: ?string, primary_email: ?string, create_payload: array<string, mixed>, update_payload: array<string, mixed>}
     */
    private function normalizeVcfCard(
        array $card,
        int $cardNumber,
        array $circlesByLookup,
        array $tagsByLookup,
        ?int $defaultCircleId,
        ?int $defaultTagId
    ): array {
        $groupLabels = $card['group_labels'];
        $fn = '';
        $structuredName = '';
        $nickname = null;
        $company = null;
        $jobTitle = null;
        $gender = null;
        $birthday = null;
        $anniversary = null;
        $notes = [];
        $phones = [];
        $emails = [];
        $addresses = [];
        $socialUrls = [];
        $circleIds = [];
        $tagIds = [];
        $newTagNames = [];

        foreach ($card['properties'] as $prop) {
            $name = $prop['name'];
            $raw = $prop['raw'];
            $types = $prop['types'];
            $groupLabel = $prop['group'] !== '' ? ($groupLabels[$prop['group']] ?? '') : '';

            switch ($name) {
                case 'FN':
                    if ($fn === '') {
                        $fn = $this->trimVcfString($this->unescapeVcfText($raw));
                    }
                    break;

                case 'N':
                    if ($structuredName === '') {
                        $parts = $this->splitVcfEscaped($raw, ';');
                        $ordered = array_values(array_filter(array_map(
                            fn (string $v): string => $this->trimVcfString($v),
                            [
                                $parts[3] ?? '',
                                $parts[1] ?? '',
                                $parts[2] ?? '',
                                $parts[0] ?? '',
                                $parts[4] ?? '',
                            ]
                        ), static fn (string $v): bool => $v !== ''));
                        $structuredName = $this->trimVcfString(implode(' ', $ordered));
                    }
                    break;

                case 'NICKNAME':
                    if ($nickname === null) {
                        $nickParts = $this->splitVcfEscaped($raw, ',');
                        $firstNick = $this->trimVcfString($nickParts[0] ?? '');
                        if ($firstNick !== '') {
                            $nickname = mb_substr($firstNick, 0, 100);
                        }
                    }
                    break;

                case 'ORG':
                    if ($company === null) {
                        $orgParts = array_values(array_filter(array_map(
                            fn (string $v): string => $this->trimVcfString($v),
                            $this->splitVcfEscaped($raw, ';')
                        ), static fn (string $v): bool => $v !== ''));
                        if ($orgParts !== []) {
                            $company = mb_substr($orgParts[0], 0, 150);
                        }
                    }
                    break;

                case 'TITLE':
                    if ($jobTitle === null) {
                        $val = $this->trimVcfString($this->unescapeVcfText($raw));
                        if ($val !== '') {
                            $jobTitle = mb_substr($val, 0, 150);
                        }
                    }
                    break;

                case 'GENDER':
                case 'X-GENDER':
                    if ($gender === null) {
                        $parts = $this->splitVcfEscaped($raw, ';');
                        $code = strtoupper(trim($parts[0] ?? ''));
                        $gender = match ($code) {
                            'F' => 'Female',
                            'M' => 'Male',
                            'O', 'N' => 'Non-binary',
                            'U' => 'Prefer not to say',
                            '' => null,
                            default => mb_substr(trim($parts[0]), 0, 40),
                        };
                    }
                    break;

                case 'TEL':
                    $num = preg_replace('/^tel:/i', '', trim($this->unescapeVcfText($raw))) ?? '';
                    $num = trim($num);
                    if ($num !== '') {
                        $phones[] = [
                            'type' => $this->resolveVcfPhoneType($types, $groupLabel),
                            'number' => mb_substr($num, 0, 50),
                            'is_primary' => $prop['is_pref'],
                        ];
                    }
                    break;

                case 'EMAIL':
                    $addr = preg_replace('/^mailto:/i', '', trim($this->unescapeVcfText($raw))) ?? '';
                    $addr = mb_strtolower(trim($addr));
                    if ($addr !== '') {
                        if (filter_var($addr, FILTER_VALIDATE_EMAIL) === false) {
                            return [
                                'error' => "Card {$cardNumber}: Email Address \"{$addr}\" is not valid.",
                                'full_name' => $fn ?: ($structuredName ?: null),
                                'primary_email' => null,
                                'create_payload' => [],
                                'update_payload' => [],
                            ];
                        }
                        $emails[] = [
                            'type' => $this->resolveVcfEmailType($types, $groupLabel),
                            'address' => mb_substr($addr, 0, 255),
                            'is_primary' => $prop['is_pref'],
                        ];
                    }
                    break;

                case 'ADR':
                    $parts = $this->splitVcfEscaped($raw, ';');
                    $poBox = $parts[0] ?? '';
                    $extended = $parts[1] ?? '';
                    $street = $parts[2] ?? '';
                    $city = $parts[3] ?? '';
                    $state = $parts[4] ?? '';
                    $postal = $parts[5] ?? '';
                    $country = $parts[6] ?? '';
                    $streetLine = implode(', ', array_filter([$street, $extended, $poBox], static fn (string $v): bool => $v !== ''));
                    if ($streetLine !== '' || $city !== '' || $state !== '' || $postal !== '' || $country !== '') {
                        $addresses[] = [
                            'label' => $this->resolveVcfAddressLabel($types, $groupLabel),
                            'street' => $streetLine !== '' ? mb_substr($streetLine, 0, 255) : null,
                            'city' => $city !== '' ? mb_substr($city, 0, 120) : null,
                            'state' => $state !== '' ? mb_substr($state, 0, 120) : null,
                            'country' => $country !== '' ? mb_substr($country, 0, 120) : null,
                            'postal_code' => $postal !== '' ? mb_substr($postal, 0, 40) : null,
                        ];
                    }
                    break;

                case 'BDAY':
                    if ($birthday === null) {
                        $parsedDate = $this->parseVcfDate($raw, 'Birthday', $cardNumber);
                        if ($parsedDate['error'] !== null) {
                            return [
                                'error' => $parsedDate['error'],
                                'full_name' => $fn ?: ($structuredName ?: null),
                                'primary_email' => null,
                                'create_payload' => [],
                                'update_payload' => [],
                            ];
                        }
                        $birthday = $parsedDate['value'];
                    }
                    break;

                case 'ANNIVERSARY':
                    if ($anniversary === null) {
                        $parsedDate = $this->parseVcfDate($raw, 'Anniversary', $cardNumber);
                        if ($parsedDate['error'] !== null) {
                            return [
                                'error' => $parsedDate['error'],
                                'full_name' => $fn ?: ($structuredName ?: null),
                                'primary_email' => null,
                                'create_payload' => [],
                                'update_payload' => [],
                            ];
                        }
                        $anniversary = $parsedDate['value'];
                    }
                    break;

                case 'X-ABDATE':
                    if ($anniversary === null && str_contains(mb_strtolower($groupLabel), 'anniversary')) {
                        $parsedDate = $this->parseVcfDate($raw, 'Anniversary', $cardNumber);
                        if ($parsedDate['error'] === null) {
                            $anniversary = $parsedDate['value'];
                        }
                    }
                    break;

                case 'URL':
                case 'X-SOCIALPROFILE':
                    $url = trim($this->unescapeVcfText($raw));
                    if ($url !== '') {
                        if ($this->hasDangerousScheme($url)) {
                            return [
                                'error' => "Card {$cardNumber}: URL uses an unsupported URI scheme.",
                                'full_name' => $fn ?: ($structuredName ?: null),
                                'primary_email' => null,
                                'create_payload' => [],
                                'update_payload' => [],
                            ];
                        }
                        $socialUrls[] = ['url' => mb_substr($url, 0, 500), 'types' => $types];
                    }
                    break;

                case 'NOTE':
                    $note = trim($this->unescapeVcfText($raw));
                    if ($note !== '') {
                        $notes[] = $note;
                    }
                    break;

                case 'CATEGORIES':
                    foreach ($this->splitVcfEscaped($raw, ',') as $token) {
                        if ($token === '' || $this->isExplicitNone($token)) {
                            continue;
                        }
                        $lookup = mb_strtolower($token);
                        if (isset($circlesByLookup[$lookup])) {
                            $circleIds[] = $circlesByLookup[$lookup]->id;
                        } elseif (isset($tagsByLookup[$lookup])) {
                            $tagIds[] = $tagsByLookup[$lookup]->id;
                        } else {
                            $newTagNames[] = mb_substr($token, 0, 80);
                        }
                    }
                    break;
            }
        }

        if ($phones !== [] && ! collect($phones)->contains('is_primary', true)) {
            $phones[0]['is_primary'] = true;
        }
        if ($emails !== [] && ! collect($emails)->contains('is_primary', true)) {
            $emails[0]['is_primary'] = true;
        }

        $primaryPhone = null;
        foreach ($phones as $phoneItem) {
            if ($phoneItem['is_primary']) {
                $primaryPhone = $phoneItem['number'];
                break;
            }
        }
        $primaryPhone ??= $phones[0]['number'] ?? null;

        $primaryEmail = null;
        foreach ($emails as $emailItem) {
            if ($emailItem['is_primary']) {
                $primaryEmail = $emailItem['address'];
                break;
            }
        }
        $primaryEmail ??= $emails[0]['address'] ?? null;

        $hasAnyContent = $fn !== ''
            || $structuredName !== ''
            || $nickname !== null
            || $company !== null
            || $jobTitle !== null
            || $gender !== null
            || $birthday !== null
            || $anniversary !== null
            || $phones !== []
            || $emails !== []
            || $addresses !== []
            || $socialUrls !== []
            || $notes !== []
            || $circleIds !== []
            || $tagIds !== []
            || $newTagNames !== [];

        if (! $hasAnyContent) {
            return [
                'skip_blank' => true,
                'error' => null,
                'full_name' => null,
                'primary_email' => null,
                'create_payload' => [],
                'update_payload' => [],
            ];
        }

        $firstAddressLabel = null;
        if ($addresses !== []) {
            $firstAddr = $addresses[0];
            $addrParts = array_values(array_filter([
                $firstAddr['street'] ?? '',
                $firstAddr['city'] ?? '',
                $firstAddr['country'] ?? '',
            ], static fn (string $v): bool => $v !== ''));
            if ($addrParts !== []) {
                $firstAddressLabel = implode(', ', $addrParts);
            }
        }

        $firstNoteLine = null;
        if ($notes !== []) {
            foreach (preg_split("/\r\n|\n|\r/", $notes[0]) ?: [] as $noteLine) {
                $cleanNoteLine = $this->trimVcfString($noteLine);
                if ($cleanNoteLine !== '') {
                    $firstNoteLine = $cleanNoteLine;
                    break;
                }
            }
        }

        $candidates = [
            $fn,
            $structuredName,
            $company ?? '',
            $nickname ?? '',
            $primaryPhone ?? '',
            $primaryEmail ?? '',
            $jobTitle ?? '',
            $firstAddressLabel ?? '',
            $socialUrls[0]['url'] ?? '',
            $firstNoteLine ?? '',
        ];

        $fullName = '';
        foreach ($candidates as $candidate) {
            $cleaned = $this->trimVcfString((string) $candidate);
            if ($cleaned !== '') {
                $fullName = $cleaned;
                break;
            }
        }

        if ($fullName === '') {
            $fullName = 'Unnamed Contact #'.$cardNumber;
        }

        if (mb_strlen($fullName) > 150) {
            $fullName = mb_substr($fullName, 0, 150);
        }

        $circleIds = array_values(array_unique($circleIds));
        if ($circleIds === [] && $defaultCircleId !== null) {
            $circleIds = [$defaultCircleId];
        }

        $tagIds = array_values(array_unique($tagIds));
        $newTagNames = array_values(array_unique($newTagNames));
        if ($tagIds === [] && $newTagNames === [] && $defaultTagId !== null) {
            $tagIds = [$defaultTagId];
        }

        [$socialsMap, $extraSocials] = $this->classifyVcfSocialUrls($socialUrls);

        $bio = $notes !== [] ? mb_substr(implode("\n\n", $notes), 0, 5000) : null;

        $createPayload = [
            'full_name' => $fullName,
            'nickname' => $nickname,
            'gender' => $gender,
            'company' => $company,
            'job_title' => $jobTitle,
            'birthday' => $birthday,
            'anniversary' => $anniversary,
            'bio' => $bio,
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'cadence_days' => null,
            'is_favorite' => false,
            'circle_ids' => $circleIds,
            'tag_ids' => $tagIds,
            'tags' => $newTagNames,
        ];

        if ($phones !== []) {
            $createPayload['phones'] = $phones;
        }
        if ($emails !== []) {
            $createPayload['emails'] = $emails;
        }
        if ($addresses !== []) {
            $createPayload['addresses'] = $addresses;
        }
        if ($socialsMap !== []) {
            $createPayload['socials'] = $socialsMap;
        }
        if ($extraSocials !== []) {
            $createPayload['extra_socials'] = $extraSocials;
        }

        // Non-destructive update payload
        $updatePayload = ['full_name' => $fullName];
        foreach ([
            'nickname' => $nickname,
            'gender' => $gender,
            'company' => $company,
            'job_title' => $jobTitle,
            'birthday' => $birthday,
            'anniversary' => $anniversary,
            'bio' => $bio,
        ] as $field => $val) {
            if ($val !== null) {
                $updatePayload[$field] = $val;
            }
        }
        if ($phones !== []) {
            $updatePayload['phones'] = $phones;
        }
        if ($emails !== []) {
            $updatePayload['emails'] = $emails;
        }
        if ($addresses !== []) {
            $updatePayload['addresses'] = $addresses;
        }
        if ($socialsMap !== []) {
            $updatePayload['socials'] = $socialsMap;
        }
        if ($extraSocials !== []) {
            $updatePayload['extra_socials'] = $extraSocials;
        }
        if ($circleIds !== []) {
            $updatePayload['circle_ids'] = $circleIds;
        }
        if ($tagIds !== [] || $newTagNames !== []) {
            $updatePayload['tag_ids'] = $tagIds;
            $updatePayload['tags'] = $newTagNames;
        }

        return [
            'error' => null,
            'full_name' => $fullName,
            'primary_email' => $primaryEmail,
            'create_payload' => $createPayload,
            'update_payload' => $updatePayload,
        ];
    }

    /**
     * @param  list<string>  $types
     */
    private function resolveVcfPhoneType(array $types, string $groupLabel): string
    {
        $combined = strtoupper(implode(' ', $types).' '.$groupLabel);
        if (str_contains($combined, 'WHATSAPP')) {
            return 'WhatsApp';
        }
        if (str_contains($combined, 'CELL') || str_contains($combined, 'MOBILE') || str_contains($combined, 'IPHONE')) {
            return 'Mobile';
        }
        if (str_contains($combined, 'WORK')) {
            return 'Work';
        }
        if (str_contains($combined, 'HOME')) {
            return 'Home';
        }
        if (str_contains($combined, 'OTHER')) {
            return 'Other';
        }

        return 'Mobile';
    }

    /**
     * @param  list<string>  $types
     */
    private function resolveVcfEmailType(array $types, string $groupLabel): string
    {
        $combined = strtoupper(implode(' ', $types).' '.$groupLabel);
        if (str_contains($combined, 'WORK')) {
            return 'Work';
        }
        if (str_contains($combined, 'OTHER')) {
            return 'Other';
        }

        return 'Personal';
    }

    /**
     * @param  list<string>  $types
     */
    private function resolveVcfAddressLabel(array $types, string $groupLabel): string
    {
        $combined = strtoupper(implode(' ', $types).' '.$groupLabel);
        if (str_contains($combined, 'WORK')) {
            return 'Work';
        }
        if (str_contains($combined, 'OTHER')) {
            return 'Other';
        }
        if (str_contains($combined, 'HOME')) {
            return 'Home';
        }
        if ($groupLabel !== '') {
            return mb_substr($groupLabel, 0, 30);
        }

        return 'Home';
    }

    /**
     * @return array{value: ?string, error: ?string}
     */
    private function parseVcfDate(string $raw, string $label, int $cardNumber): array
    {
        $trimmed = trim($this->unescapeVcfText($raw));
        if ($trimmed === '' || $this->isExplicitNone($trimmed)) {
            return ['value' => null, 'error' => null];
        }

        // Yearless vCard 4.0 dates like --1205 or --12-05
        if (str_starts_with($trimmed, '--')) {
            return ['value' => null, 'error' => null];
        }

        if (preg_match('/^(\d{4})-?(\d{2})-?(\d{2})(?:[T\s].*)?$/', $trimmed, $m) === 1) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            $day = (int) $m[3];
            if (checkdate($month, $day, $year)) {
                return ['value' => sprintf('%04d-%02d-%02d', $year, $month, $day), 'error' => null];
            }
        }

        return [
            'value' => null,
            'error' => "Card {$cardNumber}: {$label} \"{$trimmed}\" is not a valid date.",
        ];
    }

    /**
     * @param  list<array{url: string, types: list<string>}>  $items
     * @return array{0: array<string, string>, 1: list<array{platform: string, url: string}>}
     */
    private function classifyVcfSocialUrls(array $items): array
    {
        $socialsMap = [];
        $extraSocials = [];

        foreach ($items as $item) {
            $url = $item['url'];
            $lowerUrl = mb_strtolower($url);
            $typesUpper = implode(' ', $item['types']);

            $platformKey = match (true) {
                str_contains($lowerUrl, 'linkedin.com') || str_contains($typesUpper, 'LINKEDIN') => 'linkedin',
                str_contains($lowerUrl, 'instagram.com') || str_contains($typesUpper, 'INSTAGRAM') => 'instagram',
                str_contains($lowerUrl, 'x.com/') || str_contains($lowerUrl, 'twitter.com') || str_contains($typesUpper, 'TWITTER') => 'x',
                str_contains($lowerUrl, 'facebook.com') || str_contains($typesUpper, 'FACEBOOK') => 'facebook',
                default => 'website',
            };

            if (! array_key_exists($platformKey, $socialsMap)) {
                $socialsMap[$platformKey] = $url;
            } else {
                $label = match ($platformKey) {
                    'linkedin' => 'LinkedIn',
                    'instagram' => 'Instagram',
                    'x' => 'X',
                    'facebook' => 'Facebook',
                    default => 'Website',
                };
                $extraSocials[] = ['platform' => $label, 'url' => $url];
            }
        }

        return [$socialsMap, $extraSocials];
    }
}
