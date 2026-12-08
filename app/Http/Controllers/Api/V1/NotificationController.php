<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\NotificationFeedService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationFeedService $notificationFeedService): JsonResponse
    {
        $limit = $request->query('limit');
        $days = $request->query('days');

        $payload = $notificationFeedService->buildFeed(
            is_numeric($limit) ? (int) $limit : 30,
            is_numeric($days) ? (int) $days : 7
        );

        return ApiResponse::success($payload, 'Notifications retrieved.');
    }
}
