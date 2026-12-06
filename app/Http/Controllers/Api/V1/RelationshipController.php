<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Relationships\StoreRelationshipRequest;
use App\Http\Requests\Api\V1\Relationships\UpdateRelationshipRequest;
use App\Models\Relationship;
use App\Services\NetworkMapService;
use App\Services\RelationshipService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RelationshipController extends Controller
{
    public function __construct(
        private readonly RelationshipService $relationshipService,
        private readonly NetworkMapService $networkMapService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $ownerMeta = $this->networkMapService->ownerMeta($request->user());
        $items = $this->relationshipService->listRelationships($request->query());

        $relationships = $items
            ->map(static fn (Relationship $relationship): array => $relationship->toApiArray($ownerMeta))
            ->values();

        return ApiResponse::success([
            'relationships' => $relationships,
            'total' => $relationships->count(),
        ], 'Relationships retrieved.');
    }

    public function store(StoreRelationshipRequest $request): JsonResponse
    {
        $ownerMeta = $this->networkMapService->ownerMeta($request->user());
        $relationship = $this->relationshipService->create($request->validated());

        return ApiResponse::success([
            'relationship' => $relationship->toApiArray($ownerMeta),
            'graph_edge' => $relationship->toGraphEdgeArray(),
        ], 'Relationship linked successfully.', 201);
    }

    public function show(Request $request, Relationship $relationship): JsonResponse
    {
        $ownerMeta = $this->networkMapService->ownerMeta($request->user());
        $relationship->load(['fromContact.circles', 'toContact.circles', 'relationshipType']);

        return ApiResponse::success([
            'relationship' => $relationship->toApiArray($ownerMeta),
            'graph_edge' => $relationship->toGraphEdgeArray(),
        ], 'Relationship retrieved.');
    }

    public function update(UpdateRelationshipRequest $request, Relationship $relationship): JsonResponse
    {
        $ownerMeta = $this->networkMapService->ownerMeta($request->user());
        $updated = $this->relationshipService->update($relationship, $request->validated());

        return ApiResponse::success([
            'relationship' => $updated->toApiArray($ownerMeta),
            'graph_edge' => $updated->toGraphEdgeArray(),
        ], 'Relationship updated successfully.');
    }

    public function destroy(Relationship $relationship): JsonResponse
    {
        $this->relationshipService->delete($relationship);

        return ApiResponse::success(null, 'Relationship removed successfully.');
    }
}
