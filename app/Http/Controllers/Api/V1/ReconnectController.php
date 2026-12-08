<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reconnect\ProcessCheckinRequest;
use App\Http\Requests\Api\V1\Reconnect\UpdateCadenceRequest;
use App\Models\Contact;
use App\Services\ReconnectQueueService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReconnectController extends Controller
{
    public function __construct(private readonly ReconnectQueueService $reconnectQueueService)
    {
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
}
