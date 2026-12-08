<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reminders\StoreReminderRequest;
use App\Http\Requests\Api\V1\Reminders\UpdateReminderRequest;
use App\Models\Reminder;
use App\Services\ReminderEmailService;
use App\Services\ReminderIcsService;
use App\Services\ReminderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReminderController extends Controller
{
    public function __construct(
        private readonly ReminderService $reminderService,
        private readonly ReminderEmailService $reminderEmailService,
        private readonly ReminderIcsService $reminderIcsService
    ) {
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
        $emailDelivery = $this->reminderEmailService->sendDueForReminder($reminder);

        $message = 'Reminder saved successfully.';
        if ($emailDelivery['triggered'] && $emailDelivery['sent']) {
            $message = 'Reminder saved successfully. Email reminder and .ics calendar invite sent.';
        } elseif ($emailDelivery['triggered'] && ! $emailDelivery['sent']) {
            $message = 'Reminder saved successfully, but email delivery failed and will retry automatically.';
        }

        return ApiResponse::success([
            'reminder' => $reminder->toApiArray(),
            'email_delivery' => $emailDelivery,
        ], $message, 201);
    }

    public function show(Reminder $reminder): JsonResponse
    {
        $reminder->load(['contact.circles', 'contact.addresses']);

        return ApiResponse::success([
            'reminder' => $reminder->toApiArray(),
        ], 'Reminder retrieved.');
    }

    public function inviteIcs(Reminder $reminder): Response
    {
        $reminder->loadMissing('contact.circles');
        $owner = $this->reminderEmailService->resolveOwnerRecipient();
        $ownerEmail = $owner['email'] ?? (string) config('ppn.owner.email', 'owner@privatenetwork.local');
        $ownerName = $owner['name'] ?? (string) config('ppn.owner.name', 'Owner');

        $ics = $this->reminderIcsService->buildInvite($reminder, $ownerEmail, $ownerName);
        $filename = $this->reminderIcsService->buildFilename($reminder);

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8; method=REQUEST',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function update(UpdateReminderRequest $request, Reminder $reminder): JsonResponse
    {
        $updated = $this->reminderService->update($reminder, $request->validated());
        $emailDelivery = $this->reminderEmailService->sendDueForReminder($updated);

        $message = 'Reminder updated successfully.';
        if ($emailDelivery['triggered'] && $emailDelivery['sent']) {
            $message = 'Reminder updated successfully. Email reminder and .ics calendar invite sent.';
        } elseif ($emailDelivery['triggered'] && ! $emailDelivery['sent']) {
            $message = 'Reminder updated successfully, but email delivery failed and will retry automatically.';
        }

        return ApiResponse::success([
            'reminder' => $updated->toApiArray(),
            'email_delivery' => $emailDelivery,
        ], $message);
    }

    public function sendEmail(Reminder $reminder): JsonResponse
    {
        if (($reminder->status ?: Reminder::STATUS_PENDING) !== Reminder::STATUS_PENDING) {
            return ApiResponse::error(
                'Only pending reminders can send email notifications.',
                422,
                'REMINDER_NOT_PENDING'
            );
        }

        $result = $this->reminderEmailService->sendNow($reminder);

        if (! $result['sent']) {
            return ApiResponse::error(
                $result['error'] ?: 'Unable to send reminder email.',
                500,
                'MAIL_DELIVERY_FAILED'
            );
        }

        return ApiResponse::success([
            'email_delivery' => $result,
        ], 'Reminder email and .ics calendar invite sent to '.$result['recipient'].'.');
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
