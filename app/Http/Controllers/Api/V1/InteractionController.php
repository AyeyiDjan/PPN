<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Interactions\StoreInteractionRequest;
use App\Http\Requests\Api\V1\Interactions\UpdateInteractionRequest;
use App\Models\Interaction;
use App\Services\InteractionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InteractionController extends Controller
{
    public function __construct(private readonly InteractionService $interactionService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->interactionService->queryList($request->query());

        $interactions = collect($paginator->items())
            ->map(static fn (Interaction $interaction): array => $interaction->toApiArray())
            ->values();

        return ApiResponse::success([
            'interactions' => $interactions,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ], 'Interactions retrieved.');
    }

    public function store(StoreInteractionRequest $request): JsonResponse
    {
        $interaction = $this->interactionService->create($request->validated());

        return ApiResponse::success([
            'interaction' => $interaction->toApiArray(),
        ], 'Interaction logged successfully.', 201);
    }

    public function show(Interaction $interaction): JsonResponse
    {
        $interaction->load('contact');

        return ApiResponse::success([
            'interaction' => $interaction->toApiArray(),
        ], 'Interaction retrieved.');
    }

    public function update(UpdateInteractionRequest $request, Interaction $interaction): JsonResponse
    {
        $updated = $this->interactionService->update($interaction, $request->validated());

        return ApiResponse::success([
            'interaction' => $updated->toApiArray(),
        ], 'Interaction updated successfully.');
    }

    public function destroy(Interaction $interaction): JsonResponse
    {
        $this->interactionService->delete($interaction);

        return ApiResponse::success(null, 'Interaction deleted successfully.');
    }
}
