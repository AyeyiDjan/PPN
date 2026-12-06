<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Contacts\ImportContactsRequest;
use App\Services\ContactExportService;
use App\Services\ContactImportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

class ContactImportController extends Controller
{
    public function __construct(
        private readonly ContactImportService $importService,
        private readonly ContactExportService $exportService
    ) {
    }

    public function export(Request $request): Response|JsonResponse
    {
        $format = strtolower((string) $request->query('format', 'csv'));
        if (! in_array($format, ['csv', 'vcf'], true)) {
            return ApiResponse::error(
                'Unsupported export format. Please choose csv or vcf.',
                422,
                'INVALID_EXPORT_FORMAT'
            );
        }

        $dateStamp = now()->format('Y-m-d');
        $filters = $request->query();

        if ($format === 'vcf') {
            $vcf = $this->exportService->exportVcf($filters);

            return response($vcf, 200, [
                'Content-Type' => 'text/vcard; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="ppn-contacts-'.$dateStamp.'.vcf"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        $csv = $this->exportService->exportCsv($filters);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="ppn-contacts-'.$dateStamp.'.csv"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function downloadTemplate(Request $request): Response
    {
        $format = strtolower((string) $request->query('format', 'xlsx'));

        if ($format === 'csv') {
            $csv = $this->importService->generateCsvTemplate();

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="ppn-contacts-template.csv"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        $xlsx = $this->importService->generateXlsxTemplate();

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="ppn-contacts-template.xlsx"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function import(ImportContactsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $result = $this->importService->import($request->file('import_file'), [
                'default_circle_id' => $validated['default_circle_id'] ?? null,
                'default_tag_id' => $validated['default_tag_id'] ?? null,
                'duplicate_mode' => $validated['duplicate_mode'] ?? 'skip',
            ]);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422, 'INVALID_IMPORT_FILE');
        }

        if ($result['total_rows'] === 0) {
            return ApiResponse::error(
                'No contact rows were found in the uploaded file. Add at least one contact row below the header.',
                422,
                'EMPTY_IMPORT',
                $result
            );
        }

        if (
            $result['imported_count'] === 0
            && $result['updated_count'] === 0
            && $result['skipped_count'] === 0
            && $result['failed_count'] > 0
        ) {
            return ApiResponse::error(
                'No contacts could be imported. Please review the row errors below.',
                422,
                'IMPORT_VALIDATION_FAILED',
                $result
            );
        }

        $parts = [];
        if ($result['imported_count'] > 0) {
            $parts[] = $result['imported_count'].' imported';
        }
        if ($result['updated_count'] > 0) {
            $parts[] = $result['updated_count'].' updated';
        }
        if ($result['skipped_count'] > 0) {
            $parts[] = $result['skipped_count'].' skipped';
        }
        if ($result['failed_count'] > 0) {
            $parts[] = $result['failed_count'].' failed';
        }

        $message = 'Batch import finished: '.implode(', ', $parts).'.';
        $statusCode = $result['imported_count'] > 0 ? 201 : 200;

        return ApiResponse::success($result, $message, $statusCode);
    }

    public function prepare(ImportContactsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $batch = $this->importService->prepareBatch(
                $request->file('import_file'),
                (int) $request->user()->id,
                [
                    'default_circle_id' => $validated['default_circle_id'] ?? null,
                    'default_tag_id' => $validated['default_tag_id'] ?? null,
                    'duplicate_mode' => $validated['duplicate_mode'] ?? 'skip',
                ]
            );
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422, 'INVALID_IMPORT_FILE');
        }

        if ($batch['total_rows'] === 0) {
            return ApiResponse::error(
                'No contact rows were found in the uploaded file. Add at least one contact row below the header.',
                422,
                'EMPTY_IMPORT',
                $batch
            );
        }

        return ApiResponse::success(
            $batch,
            'File parsed. Ready to import '.$batch['total_rows'].' contact(s).'
        );
    }

    public function processChunk(Request $request, string $batchId): JsonResponse
    {
        $validated = $request->validate([
            'offset' => ['required', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $chunk = $this->importService->processBatchChunk(
            $batchId,
            (int) $request->user()->id,
            (int) $validated['offset'],
            (int) ($validated['limit'] ?? 10)
        );

        if ($chunk === null) {
            return ApiResponse::error('Import batch not found or already completed.', 404, 'NOT_FOUND');
        }

        return ApiResponse::success($chunk, 'Chunk processed.');
    }

    public function cancelBatch(Request $request, string $batchId): JsonResponse
    {
        $cancelled = $this->importService->cancelBatch($batchId, (int) $request->user()->id);

        return ApiResponse::success(['cancelled' => $cancelled], 'Import cancelled.');
    }
}
