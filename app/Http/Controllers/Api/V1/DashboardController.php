<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DashboardStatsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardStatsService $dashboardStatsService)
    {
    }

    public function stats(Request $request): JsonResponse
    {
        $validated = $this->validateDashboardQuery($request);

        $payload = $this->dashboardStatsService->buildAll(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null,
            (int) ($validated['limit'] ?? 5),
            (int) ($validated['circles_limit'] ?? 5)
        );

        return ApiResponse::success($payload, 'Dashboard stats retrieved.');
    }

    public function highlight(Request $request): JsonResponse
    {
        $validated = $this->validateDashboardQuery($request);
        $range = $this->dashboardStatsService->resolveDateRange(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null
        );

        return ApiResponse::success([
            'date_range' => $this->dashboardStatsService->formatDateRangeForApi($range),
            'highlight' => $this->dashboardStatsService->buildHighlight(null, $range),
        ], 'Dashboard highlight retrieved.');
    }

    public function contactsStat(Request $request): JsonResponse
    {
        $validated = $this->validateDashboardQuery($request);
        $range = $this->dashboardStatsService->resolveDateRange(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null
        );

        return ApiResponse::success([
            'date_range' => $this->dashboardStatsService->formatDateRangeForApi($range),
            'contacts_stat' => $this->dashboardStatsService->buildContactsStat($range),
        ], 'Contacts stat retrieved.');
    }

    public function reconnectStat(Request $request): JsonResponse
    {
        $validated = $this->validateDashboardQuery($request);
        $range = $this->dashboardStatsService->resolveDateRange(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null
        );

        return ApiResponse::success([
            'date_range' => $this->dashboardStatsService->formatDateRangeForApi($range),
            'reconnect_stat' => $this->dashboardStatsService->buildReconnectStat($range),
        ], 'Reconnect stat retrieved.');
    }

    public function activity(Request $request): JsonResponse
    {
        $validated = $this->validateDashboardQuery($request);
        $range = $this->dashboardStatsService->resolveDateRange(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null
        );

        return ApiResponse::success([
            'date_range' => $this->dashboardStatsService->formatDateRangeForApi($range),
            'activity_chart' => $this->dashboardStatsService->buildActivityChart($range),
        ], 'Relationship activity retrieved.');
    }

    public function upcoming(Request $request): JsonResponse
    {
        $validated = $this->validateDashboardQuery($request);
        $range = $this->dashboardStatsService->resolveDateRange(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null
        );

        $limit = (int) ($validated['limit'] ?? 5);
        $items = $this->dashboardStatsService->buildUpcomingItems($limit, null, $range);

        return ApiResponse::success([
            'date_range' => $this->dashboardStatsService->formatDateRangeForApi($range),
            'upcoming_items' => $items,
            'total' => count($items),
            'limit' => $limit,
        ], 'Upcoming items retrieved.');
    }

    public function circlesOverview(Request $request): JsonResponse
    {
        $validated = $this->validateDashboardQuery($request);
        $range = $this->dashboardStatsService->resolveDateRange(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null
        );

        $circlesLimit = (int) ($validated['circles_limit'] ?? 5);

        return ApiResponse::success(array_merge(
            ['date_range' => $this->dashboardStatsService->formatDateRangeForApi($range)],
            $this->dashboardStatsService->buildCirclesOverviewResponse($circlesLimit, null, $range)
        ), 'Circles overview retrieved.');
    }

    public function networkBreakdown(Request $request): JsonResponse
    {
        $validated = $this->validateDashboardQuery($request);
        $range = $this->dashboardStatsService->resolveDateRange(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null
        );

        return ApiResponse::success([
            'date_range' => $this->dashboardStatsService->formatDateRangeForApi($range),
            'network_donut' => $this->dashboardStatsService->buildNetworkDonut($range),
        ], 'Network breakdown retrieved.');
    }

    /**
     * Validate optional dashboard date-range and limit query parameters.
     *
     * @return array<string, mixed>
     */
    private function validateDashboardQuery(Request $request): array
    {
        $endDateRules = ['sometimes', 'nullable', 'date_format:Y-m-d'];
        if (
            $request->filled('start_date')
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('start_date')) === 1
        ) {
            $endDateRules[] = 'after_or_equal:start_date';
        }

        return $request->validate([
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'end_date' => $endDateRules,
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'circles_limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);
    }
}
