<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Services\NetworkMapService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NetworkMapController extends Controller
{
    public function __construct(private readonly NetworkMapService $networkMapService)
    {
    }

    public function map(Request $request): JsonResponse
    {
        return ApiResponse::success(
            $this->networkMapService->buildPayload($request->user()),
            'Network map retrieved.'
        );
    }

    public function path(Request $request): JsonResponse
    {
        $endpointRule = static function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === 'owner') {
                return;
            }

            if ((is_int($value) || ctype_digit((string) $value)) && (int) $value > 0) {
                if (Contact::query()->whereKey((int) $value)->exists()) {
                    return;
                }
            }

            $fail("The {$attribute} parameter must be 'owner' or an existing contact ID.");
        };

        $validated = $request->validate([
            'from' => ['required', $endpointRule],
            'to' => ['required', $endpointRule],
            'include_owner' => ['sometimes', 'nullable'],
        ]);

        $includeOwner = true;
        if (array_key_exists('include_owner', $validated) && $validated['include_owner'] !== null && $validated['include_owner'] !== '') {
            $parsed = filter_var($validated['include_owner'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $includeOwner = $parsed;
            }
        }

        $result = $this->networkMapService->findShortestPath(
            (string) $validated['from'],
            (string) $validated['to'],
            $includeOwner,
            $request->user()
        );

        $message = $result['found']
            ? 'Connection path found.'
            : 'No connection path exists yet between these two people.';

        return ApiResponse::success($result, $message);
    }
}
