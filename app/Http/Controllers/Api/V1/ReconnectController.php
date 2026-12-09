<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reconnect\ProcessCheckinRequest;
use App\Http\Requests\Api\V1\Reconnect\UpdateCadenceRequest;
use App\Models\Contact;
use App\Services\CheckinEmailService;
use App\Services\ReconnectQueueService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReconnectController extends Controller
{
    public function __construct(
        private readonly ReconnectQueueService $reconnectQueueService,
        private readonly CheckinEmailService $checkinEmailService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $payload = $this->reconnectQueueService->listQueue($request->query());

        return ApiResponse::success($payload, 'Reconnect queue retrieved.');
    }

    public function processCheckin(ProcessCheckinRequest $request): JsonResponse
    {
        $validated = $request->validated();
        /** @var Contact $contact */
        $contact = Contact::query()->findOrFail((int) $validated['contact_id']);

        if ($validated['mode'] === 'snooze') {
            $result = $this->reconnectQueueService->snooze($contact, $validated);

            return ApiResponse::success($result, 'Check-in reminder snoozed.');
        }

        $result = $this->reconnectQueueService->logCheckin($contact, $validated);
        $nextLabel = $result['item']['next_checkin_label'] ?? null;
        $message = $nextLabel
            ? "Check-in logged for {$contact->full_name}. Next check-in due {$nextLabel}."
            : "Check-in logged for {$contact->full_name} in Interaction Log (assign a circle or custom cadence to schedule recurring check-ins).";

        return ApiResponse::success($result, $message, 201);
    }

    public function updateCadence(UpdateCadenceRequest $request, Contact $contact): JsonResponse
    {
        $result = $this->reconnectQueueService->updateCadence($contact, $request->validated());

        return ApiResponse::success($result, 'Cadence settings updated.');
    }

    public function sendWeeklyDigest(): JsonResponse
    {
        $result = $this->checkinEmailService->sendWeeklyDigest(force: true);

        if ($result['empty']) {
            return ApiResponse::error(
                'No check-ins are overdue or due in the next 7 days.',
                422,
                'NO_CHECKINS_DUE'
            );
        }

        if (! $result['sent']) {
            return ApiResponse::error(
                $result['error'] ?: 'Unable to send weekly check-ins digest.',
                500,
                'MAIL_DELIVERY_FAILED'
            );
        }

        return ApiResponse::success([
            'weekly_digest' => $result,
        ], "Weekly check-ins list ({$result['count']} contacts) sent to {$result['recipient']}.");
    }

    public function sendContactEmail(Contact $contact): JsonResponse
    {
        if (! $contact->cadence_enabled || $contact->effectiveNextCheckinDate() === null) {
            return ApiResponse::error(
                'This contact does not have an active scheduled check-in.',
                422,
                'CHECKIN_NOT_SCHEDULED'
            );
        }

        $result = $this->checkinEmailService->sendNowForContact($contact);

        if (! $result['sent']) {
            return ApiResponse::error(
                $result['error'] ?: 'Unable to send check-in reminder email.',
                500,
                'MAIL_DELIVERY_FAILED'
            );
        }

        return ApiResponse::success([
            'email_delivery' => $result,
        ], "Check-in reminder and .ics calendar invite sent to {$result['recipient']}.");
    }
}
