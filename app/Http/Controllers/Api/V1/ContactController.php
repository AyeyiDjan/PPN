<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Contacts\StoreContactRequest;
use App\Http\Requests\Api\V1\Contacts\UpdateContactRequest;
use App\Http\Requests\Api\V1\Contacts\UploadContactPhotoRequest;
use App\Models\Contact;
use App\Services\ContactService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ContactController extends Controller
{
    public function __construct(private readonly ContactService $contactService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->contactService->queryList($request->query());

        $contacts = collect($paginator->items())
            ->map(static fn (Contact $contact): array => $contact->toApiArray())
            ->values();

        return ApiResponse::success([
            'contacts' => $contacts,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ], 'Contacts retrieved.');
    }

    public function search(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', '');
        $limit = (int) $request->query('limit', 10);

        $results = $this->contactService->quickSearch($q, $request->query(), $limit);

        return ApiResponse::success($results, 'Search results retrieved.');
    }

    public function store(StoreContactRequest $request): JsonResponse
    {
        $contact = $this->contactService->create(
            $request->validated(),
            $request->file('photo')
        );

        return ApiResponse::success([
            'contact' => $contact->toApiArray(),
        ], 'Contact created successfully.', 201);
    }

    public function show(Contact $contact): JsonResponse
    {
        $contact->load([
            'phones',
            'emails',
            'addresses',
            'socials',
            'customAttributes',
            'circles',
            'tags',
        ]);

        return ApiResponse::success([
            'contact' => $contact->toApiArray(),
        ], 'Contact retrieved.');
    }

    public function update(UpdateContactRequest $request, Contact $contact): JsonResponse
    {
        $updated = $this->contactService->update(
            $contact,
            $request->validated(),
            $request->file('photo')
        );

        return ApiResponse::success([
            'contact' => $updated->toApiArray(),
        ], 'Contact updated successfully.');
    }

    public function destroy(Contact $contact): JsonResponse
    {
        $this->contactService->delete($contact);

        return ApiResponse::success(null, 'Contact deleted successfully.');
    }

    public function uploadPhoto(UploadContactPhotoRequest $request, Contact $contact): JsonResponse
    {
        $updated = $this->contactService->storePhoto($contact, $request->file('photo'));

        return ApiResponse::success([
            'contact' => $updated->toApiArray(),
        ], 'Contact photo uploaded successfully.');
    }

    public function showPhoto(Contact $contact): Response|JsonResponse
    {
        $photo = $this->contactService->decryptPhoto($contact);
        if ($photo === null) {
            return ApiResponse::error('Contact photo not found.', 404, 'NOT_FOUND');
        }

        return response($photo['content'], 200, [
            'Content-Type' => $photo['mime'],
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function deletePhoto(Contact $contact): JsonResponse
    {
        $updated = $this->contactService->deletePhoto($contact);

        return ApiResponse::success([
            'contact' => $updated->toApiArray(),
        ], 'Contact photo deleted successfully.');
    }
}
