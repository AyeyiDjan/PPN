<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Relationships\StoreRelationshipTypeRequest;
use App\Http\Requests\Api\V1\Relationships\UpdateRelationshipTypeRequest;
use App\Models\RelationshipType;
use App\Services\RelationshipService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RelationshipTypeController extends Controller
{
    public function __construct(private readonly RelationshipService $relationshipService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $types = $this->relationshipService
            ->listTypes($request->query())
            ->map(static fn (RelationshipType $type): array => $type->toApiArray())
            ->values();

        return ApiResponse::success([
            'relationship_types' => $types,
            'grouped' => $this->relationshipService->groupedTypes(),
            'total' => $types->count(),
        ], 'Relationship types retrieved.');
    }

    public function store(StoreRelationshipTypeRequest $request): JsonResponse
    {
        $type = $this->relationshipService->createType($request->validated());

        return ApiResponse::success([
            'relationship_type' => $type->toApiArray(),
        ], 'Relationship type created successfully.', 201);
    }

    public function show(RelationshipType $relationshipType): JsonResponse
    {
        return ApiResponse::success([
            'relationship_type' => $relationshipType->toApiArray(),
        ], 'Relationship type retrieved.');
    }

    public function update(UpdateRelationshipTypeRequest $request, RelationshipType $relationshipType): JsonResponse
    {
        if ($relationshipType->is_system) {
            return ApiResponse::error(
                'Built-in system relationship types cannot be modified.',
                403,
                'SYSTEM_TYPE_PROTECTED'
            );
        }

        $updated = $this->relationshipService->updateType($relationshipType, $request->validated());

        return ApiResponse::success([
            'relationship_type' => $updated->toApiArray(),
        ], 'Relationship type updated successfully.');
    }

    public function destroy(RelationshipType $relationshipType): JsonResponse
    {
        if ($relationshipType->is_system) {
            return ApiResponse::error(
                'Built-in system relationship types cannot be deleted.',
                403,
                'SYSTEM_TYPE_PROTECTED'
            );
        }

        $this->relationshipService->deleteType($relationshipType);

        return ApiResponse::success(null, 'Relationship type deleted successfully.');
    }
}
