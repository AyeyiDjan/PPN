<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\GlobalSearchService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __construct(private readonly GlobalSearchService $globalSearchService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', '');
        $limit = (int) $request->query('limit', 6);
        $group = (string) $request->query('group', 'all');
        $ownerName = $request->user()?->name;

        $payload = $this->globalSearchService->search($q, $limit, $group, $ownerName);

        return ApiResponse::success($payload, 'Search results retrieved.');
    }
}
