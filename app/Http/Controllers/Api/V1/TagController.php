<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Tags\StoreTagRequest;
use App\Http\Requests\Api\V1\Tags\UpdateTagRequest;
use App\Models\Tag;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $color = strtoupper(trim((string) $request->query('color', '')));

        $query = Tag::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhere('description', 'like', $like);
                });
            })
            ->when(preg_match('/^#[0-9A-F]{6}$/', $color) === 1, static function ($query) use ($color): void {
                $query->where('color', $color);
            })
            ->orderBy('name');

        if ($request->hasAny(['page', 'per_page'])) {
            $perPage = max(1, min(100, (int) $request->query('per_page', 8)));
            $page = max(1, (int) $request->query('page', 1));
            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            $tags = collect($paginator->items())
                ->map(static fn (Tag $tag): array => $tag->toApiArray())
                ->values();

            return ApiResponse::success([
                'tags' => $tags,
                'total' => $paginator->total(),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ], 'Tags retrieved.');
        }

        $tags = $query->get()
            ->map(static fn (Tag $tag): array => $tag->toApiArray())
            ->values();

        return ApiResponse::success([
            'tags' => $tags,
            'total' => $tags->count(),
        ], 'Tags retrieved.');
    }

    public function store(StoreTagRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $tag = Tag::query()->create([
            'name' => $validated['name'],
            'slug' => Tag::generateUniqueSlug($validated['name']),
            'color' => $validated['color'] ?? '#072F1F',
            'description' => $validated['description'] ?? null,
        ]);

        return ApiResponse::success([
            'tag' => $tag->toApiArray(),
        ], 'Tag created successfully.', 201);
    }

    public function show(Tag $tag): JsonResponse
    {
        return ApiResponse::success([
            'tag' => $tag->toApiArray(),
        ], 'Tag retrieved.');
    }

    public function update(UpdateTagRequest $request, Tag $tag): JsonResponse
    {
        $validated = $request->validated();
        $updates = [
            'name' => $validated['name'],
        ];

        if ($validated['name'] !== $tag->name) {
            $updates['slug'] = Tag::generateUniqueSlug($validated['name'], $tag->id);
        }

        if (array_key_exists('color', $validated) && $validated['color'] !== null) {
            $updates['color'] = $validated['color'];
        }

        if (array_key_exists('description', $validated)) {
            $updates['description'] = $validated['description'];
        }

        $tag->forceFill($updates)->save();

        return ApiResponse::success([
            'tag' => $tag->fresh()->toApiArray(),
        ], 'Tag updated successfully.');
    }

    public function destroy(Tag $tag): JsonResponse
    {
        $tag->delete();

        return ApiResponse::success(null, 'Tag deleted successfully.');
    }
}
