<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Circles\StoreCircleRequest;
use App\Http\Requests\Api\V1\Circles\UpdateCircleRequest;
use App\Models\Circle;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CircleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));

        $query = Circle::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhere('description', 'like', $like);
                });
            })
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($request->hasAny(['page', 'per_page'])) {
            $perPage = max(1, min(100, (int) $request->query('per_page', 6)));
            $page = max(1, (int) $request->query('page', 1));
            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            $circles = collect($paginator->items())
                ->map(static fn (Circle $circle): array => $circle->toApiArray())
                ->values();

            return ApiResponse::success([
                'circles' => $circles,
                'total' => $paginator->total(),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ], 'Circles retrieved.');
        }

        $circles = $query->get()
            ->map(static fn (Circle $circle): array => $circle->toApiArray())
            ->values();

        return ApiResponse::success([
            'circles' => $circles,
            'total' => $circles->count(),
        ], 'Circles retrieved.');
    }

    public function store(StoreCircleRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $circle = Circle::query()->create([
            'name' => $validated['name'],
            'slug' => Circle::generateUniqueSlug($validated['name']),
            'color' => $validated['color'] ?? '#072F1F',
            'cadence_days' => $validated['cadence_days'] ?? null,
            'description' => $validated['description'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        return ApiResponse::success([
            'circle' => $circle->toApiArray(),
        ], 'Circle created successfully.', 201);
    }

    public function show(Circle $circle): JsonResponse
    {
        return ApiResponse::success([
            'circle' => $circle->toApiArray(),
        ], 'Circle retrieved.');
    }

    public function update(UpdateCircleRequest $request, Circle $circle): JsonResponse
    {
        $validated = $request->validated();
        $updates = [
            'name' => $validated['name'],
        ];

        if ($validated['name'] !== $circle->name) {
            $updates['slug'] = Circle::generateUniqueSlug($validated['name'], $circle->id);
        }

        if (array_key_exists('color', $validated) && $validated['color'] !== null) {
            $updates['color'] = $validated['color'];
        }

        if (array_key_exists('cadence_days', $validated)) {
            $updates['cadence_days'] = $validated['cadence_days'];
        }

        if (array_key_exists('description', $validated)) {
            $updates['description'] = $validated['description'];
        }

        if (array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null) {
            $updates['sort_order'] = $validated['sort_order'];
        }

        $circle->forceFill($updates)->save();

        return ApiResponse::success([
            'circle' => $circle->fresh()->toApiArray(),
        ], 'Circle updated successfully.');
    }

    public function destroy(Circle $circle): JsonResponse
    {
        $circle->delete();

        return ApiResponse::success(null, 'Circle deleted successfully.');
    }
}
