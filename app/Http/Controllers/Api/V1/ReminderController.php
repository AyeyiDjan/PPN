<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reminders\StoreReminderRequest;
use App\Http\Requests\Api\V1\Reminders\UpdateReminderRequest;
use App\Models\Reminder;
use App\Services\ReminderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReminderController extends Controller
{
    public function __construct(private readonly ReminderService $reminderService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $payload = $this->reminderService->listUnified($request->query());

        return ApiResponse::success($payload, 'Reminders retrieved.');
    }

    public function calendarIcs(): Response
    {
        $ics = $this->reminderService->buildIcsFeed();

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="ppn-reminders.ics"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function store(StoreReminderRequest $request): JsonResponse
    {
        $reminder = $this->reminderService->create($request->validated());

        return ApiResponse::success([
            'reminder' => $reminder->toApiArray(),
        ], 'Reminder saved successfully.', 201);
    }

    public function show(Reminder $reminder): JsonResponse
    {
        $reminder->load(['contact.circles', 'contact.addresses']);

        return ApiResponse::success([
            'reminder' => $reminder->toApiArray(),
        ], 'Reminder retrieved.');
    }

    public function update(UpdateReminderRequest $request, Reminder $reminder): JsonResponse
    {
        $updated = $this->reminderService->update($reminder, $request->validated());

        return ApiResponse::success([
            'reminder' => $updated->toApiArray(),
        ], 'Reminder updated successfully.');
    }

    public function complete(Reminder $reminder): JsonResponse
    {
        $result = $this->reminderService->complete($reminder);

        $message = $result['advanced']
            ? 'Recurring reminder advanced to next date ('.$result['next_date'].').'
            : 'Reminder marked as completed.';

        return ApiResponse::success([
            'reminder' => $result['reminder']->toApiArray(),
            'advanced' => $result['advanced'],
            'next_date' => $result['next_date'],
        ], $message);
    }

    public function reopen(Reminder $reminder): JsonResponse
    {
        $updated = $this->reminderService->reopen($reminder);

        return ApiResponse::success([
            'reminder' => $updated->toApiArray(),
        ], 'Reminder reopened.');
    }

    public function dismiss(Reminder $reminder): JsonResponse
    {
        $updated = $this->reminderService->dismiss($reminder);

        return ApiResponse::success([
            'reminder' => $updated->toApiArray(),
        ], 'Reminder dismissed.');
    }

    public function destroy(Reminder $reminder): JsonResponse
    {
        $this->reminderService->delete($reminder);

        return ApiResponse::success(null, 'Reminder deleted successfully.');
    }
}
