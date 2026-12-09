<?php

namespace App\Services;

use App\Models\Circle;
use App\Models\Contact;
use App\Models\Tag;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ContactService
{
    private const RELATIONS = [
        'phones',
        'emails',
        'addresses',
        'socials',
        'customAttributes',
        'circles',
        'tags',
    ];

    public function create(array $data, ?UploadedFile $photo = null): Contact
    {
        return DB::transaction(function () use ($data, $photo): Contact {
            $cadenceEnabled = array_key_exists('cadence_enabled', $data)
                ? (bool) $data['cadence_enabled']
                : true;

            $cadenceDays = isset($data['cadence_days']) && $data['cadence_days'] !== ''
                ? (int) $data['cadence_days']
                : null;

            $cadenceMode = $data['cadence_mode']
                ?? ($cadenceDays !== null ? 'custom' : 'circle_default');

            if ($cadenceMode === 'circle_default') {
                $cadenceDays = null;
            }

            $contact = Contact::query()->create([
                'full_name' => $data['full_name'],
                'nickname' => $data['nickname'] ?? null,
                'photo_url' => $data['photo_url'] ?? null,
                'gender' => $data['gender'] ?? null,
                'company' => $data['company'] ?? null,
                'job_title' => $data['job_title'] ?? null,
                'birthday' => $data['birthday'] ?? null,
                'anniversary' => $data['anniversary'] ?? null,
                'bio' => $data['bio'] ?? null,
                'cadence_enabled' => $cadenceEnabled,
                'cadence_mode' => $cadenceMode,
                'cadence_days' => $cadenceDays,
                'next_checkin_date' => $cadenceEnabled ? ($data['next_checkin_date'] ?? null) : null,
                'next_checkin_time' => $cadenceEnabled ? ($data['next_checkin_time'] ?? null) : null,
                'is_favorite' => (bool) ($data['is_favorite'] ?? false),
            ]);

            $this->syncRelations($contact, $data);
            $contact->load('circles');

            if ($cadenceEnabled && empty($data['next_checkin_date'])) {
                $effectiveDays = $contact->effectiveCadenceDays();
                if ($effectiveDays !== null && $effectiveDays > 0) {
                    $contact->forceFill([
                        'next_checkin_date' => now()->addDays($effectiveDays)->toDateString(),
                    ])->save();
                }
            }

            if ($photo !== null) {
                $this->persistEncryptedPhoto($contact, $photo);
            }

            return $contact->fresh(self::RELATIONS);
        });
    }

    public function update(Contact $contact, array $data, ?UploadedFile $photo = null): Contact
    {
        return DB::transaction(function () use ($contact, $data, $photo): Contact {
            $coreFields = [
                'full_name',
                'nickname',
                'photo_url',
                'gender',
                'company',
                'job_title',
                'birthday',
                'anniversary',
                'bio',
                'is_favorite',
                'next_checkin_date',
                'next_checkin_time',
            ];

            $updates = [];
            foreach ($coreFields as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = $data[$field];
                }
            }

            if (array_key_exists('cadence_enabled', $data)) {
                $updates['cadence_enabled'] = (bool) $data['cadence_enabled'];
            }

            if (array_key_exists('cadence_mode', $data) || array_key_exists('cadence_days', $data)) {
                $cadenceDays = array_key_exists('cadence_days', $data)
                    ? ($data['cadence_days'] !== null && $data['cadence_days'] !== '' ? (int) $data['cadence_days'] : null)
                    : $contact->cadence_days;

                $cadenceMode = $data['cadence_mode']
                    ?? ($cadenceDays !== null ? 'custom' : 'circle_default');

                if ($cadenceMode === 'circle_default') {
                    $cadenceDays = null;
                }

                $updates['cadence_mode'] = $cadenceMode;
                $updates['cadence_days'] = $cadenceDays;
            }

            if ($updates !== []) {
                $contact->forceFill($updates)->save();
            }

            $this->syncRelations($contact, $data);
            $contact->load('circles');

            if (! $contact->cadence_enabled) {
                if ($contact->next_checkin_date !== null) {
                    $contact->forceFill(['next_checkin_date' => null])->save();
                }
            } elseif (
                ! array_key_exists('next_checkin_date', $data)
                && $contact->next_checkin_date === null
            ) {
                $effectiveDays = $contact->effectiveCadenceDays();
                if ($effectiveDays !== null && $effectiveDays > 0) {
                    $contact->forceFill([
                        'next_checkin_date' => now()->addDays($effectiveDays)->toDateString(),
                    ])->save();
                }
            }

            if ($photo !== null) {
                $this->persistEncryptedPhoto($contact, $photo);
            } elseif (! empty($data['remove_photo'])) {
                $this->removeEncryptedPhoto($contact);
            } elseif (! empty($data['photo_url']) && ! empty($contact->photo_path)) {
                $this->deleteStoredPhotoFile($contact->photo_path);
                $contact->forceFill([
                    'photo_path' => null,
                    'photo_mime' => null,
                ])->save();
            }

            return $contact->fresh(self::RELATIONS);
        });
    }

    public function storePhoto(Contact $contact, UploadedFile $photo): Contact
    {
        $this->persistEncryptedPhoto($contact, $photo);

        return $contact->fresh(self::RELATIONS);
    }

    public function deletePhoto(Contact $contact): Contact
    {
        $this->removeEncryptedPhoto($contact);

        return $contact->fresh(self::RELATIONS);
    }

    /**
     * @return array{content: string, mime: string}|null
     */
    public function decryptPhoto(Contact $contact): ?array
    {
        if (empty($contact->photo_path) || ! Storage::disk('local')->exists($contact->photo_path)) {
            return null;
        }

        $encrypted = Storage::disk('local')->get($contact->photo_path);

        return [
            'content' => Crypt::decrypt($encrypted),
            'mime' => $contact->photo_mime ?: 'application/octet-stream',
        ];
    }

    public function delete(Contact $contact): void
    {
        $this->deleteStoredPhotoFile($contact->photo_path);
        $contact->delete();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Contact>
     */
    public function buildListQuery(array $filters): Builder
    {
        $query = Contact::query()->with(self::RELATIONS);

        $contactIds = $this->parseIntList($filters['contact_ids'] ?? null);
        if ($contactIds !== []) {
            $query->whereIn('contacts.id', $contactIds);
        }

        $excludeContactIds = $this->parseIntList($filters['exclude_contact_ids'] ?? null);
        if ($excludeContactIds !== []) {
            $query->whereNotIn('contacts.id', $excludeContactIds);
        }

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($outer) use ($like): void {
                $outer->where('full_name', 'like', $like)
                    ->orWhere('nickname', 'like', $like)
                    ->orWhere('company', 'like', $like)
                    ->orWhere('job_title', 'like', $like)
                    ->orWhere('bio', 'like', $like)
                    ->orWhereHas('phones', static fn ($q) => $q->where('number', 'like', $like))
                    ->orWhereHas('emails', static fn ($q) => $q->where('address', 'like', $like))
                    ->orWhereHas('addresses', static function ($q) use ($like): void {
                        $q->where('street', 'like', $like)
                            ->orWhere('city', 'like', $like)
                            ->orWhere('state', 'like', $like)
                            ->orWhere('country', 'like', $like);
                    })
                    ->orWhereHas('circles', static fn ($q) => $q->where('circles.name', 'like', $like))
                    ->orWhereHas('tags', static fn ($q) => $q->where('tags.name', 'like', $like))
                    ->orWhereHas('customAttributes', static function ($q) use ($like): void {
                        $q->where('name', 'like', $like)
                            ->orWhere('value', 'like', $like);
                    });
            });
        }

        $circleIds = $this->parseIntList($filters['circle_id'] ?? null);
        if ($circleIds !== []) {
            $query->whereHas('circles', static fn ($q) => $q->whereIn('circles.id', $circleIds));
        }

        $circleNames = $this->parseStringList($filters['circle'] ?? null);
        if ($circleNames !== []) {
            $query->whereHas('circles', static function ($q) use ($circleNames): void {
                $q->whereIn('circles.slug', $circleNames)
                    ->orWhereIn('circles.name', $circleNames);
            });
        }

        $tagIds = $this->parseIntList($filters['tag_id'] ?? null);
        if ($tagIds !== []) {
            $query->whereHas('tags', static fn ($q) => $q->whereIn('tags.id', $tagIds));
        }

        $tagNames = $this->parseStringList($filters['tag'] ?? null);
        if ($tagNames !== []) {
            $query->whereHas('tags', static function ($q) use ($tagNames): void {
                $q->whereIn('tags.slug', $tagNames)
                    ->orWhereIn('tags.name', $tagNames);
            });
        }

        $location = trim((string) ($filters['location'] ?? ''));
        if ($location !== '') {
            $likeLocation = '%'.$location.'%';
            $query->whereHas('addresses', static function ($q) use ($likeLocation): void {
                $q->where('city', 'like', $likeLocation)
                    ->orWhere('state', 'like', $likeLocation)
                    ->orWhere('country', 'like', $likeLocation);
            });
        }

        $company = trim((string) ($filters['company'] ?? ''));
        if ($company !== '') {
            $query->where('company', 'like', '%'.$company.'%');
        }

        $gender = trim((string) ($filters['gender'] ?? ''));
        if ($gender !== '') {
            $query->where('gender', $gender);
        }

        if (array_key_exists('favorite', $filters) && $filters['favorite'] !== '' && $filters['favorite'] !== null) {
            $favorite = filter_var($filters['favorite'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($favorite !== null) {
                $query->where('is_favorite', $favorite);
            }
        }

        if (! empty($filters['birthday_month']) && is_numeric($filters['birthday_month'])) {
            $month = (int) $filters['birthday_month'];
            if ($month >= 1 && $month <= 12) {
                $query->whereMonth('birthday', $month);
            }
        }

        $sort = (string) ($filters['sort'] ?? 'name_asc');
        match ($sort) {
            'name_desc' => $query->orderByDesc('full_name'),
            'recent' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'next_checkin' => $query
                ->orderByRaw('CASE WHEN next_checkin_date IS NULL THEN 1 ELSE 0 END, next_checkin_date ASC')
                ->orderBy('full_name'),
            default => $query->orderBy('full_name'),
        };

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function queryList(array $filters): LengthAwarePaginator
    {
        $query = $this->buildListQuery($filters);
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function quickSearch(string $q, array $filters = [], int $limit = 10): array
    {
        $limit = max(1, min(25, $limit));
        $paginator = $this->queryList(array_merge($filters, [
            'q' => $q,
            'per_page' => $limit,
            'page' => 1,
        ]));

        $contacts = collect($paginator->items())
            ->map(static fn (Contact $contact): array => $contact->toSummaryArray())
            ->values()
            ->all();

        $trimmed = trim($q);
        $circles = [];
        $tags = [];

        if ($trimmed !== '') {
            $like = '%'.$trimmed.'%';

            $circles = Circle::query()
                ->where('name', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->limit($limit)
                ->get()
                ->map(static fn (Circle $circle): array => $circle->toApiArray())
                ->values()
                ->all();

            $tags = Tag::query()
                ->where('name', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orderBy('name')
                ->limit($limit)
                ->get()
                ->map(static fn (Tag $tag): array => $tag->toApiArray())
                ->values()
                ->all();
        }

        return [
            'contacts' => $contacts,
            'circles' => $circles,
            'tags' => $tags,
            'total' => $paginator->total(),
        ];
    }

    private function syncRelations(Contact $contact, array $data): void
    {
        if (array_key_exists('phones', $data)) {
            $this->syncPhones($contact, (array) ($data['phones'] ?? []));
        }

        if (array_key_exists('emails', $data)) {
            $this->syncEmails($contact, (array) ($data['emails'] ?? []));
        }

        if (array_key_exists('addresses', $data)) {
            $this->syncAddresses($contact, (array) ($data['addresses'] ?? []));
        }

        if (array_key_exists('socials', $data) || array_key_exists('extra_socials', $data)) {
            $this->syncSocials(
                $contact,
                (array) ($data['socials'] ?? []),
                (array) ($data['extra_socials'] ?? [])
            );
        }

        if (array_key_exists('custom_attributes', $data)) {
            $this->syncCustomAttributes($contact, (array) ($data['custom_attributes'] ?? []));
        }

        if (array_key_exists('circle_ids', $data) || array_key_exists('circles', $data)) {
            $circleIds = $this->resolveCircleIds(
                (array) ($data['circle_ids'] ?? []),
                (array) ($data['circles'] ?? [])
            );
            $contact->circles()->sync($circleIds);
        }

        if (array_key_exists('tag_ids', $data) || array_key_exists('tags', $data)) {
            $tagIds = $this->resolveTagIds(
                (array) ($data['tag_ids'] ?? []),
                (array) ($data['tags'] ?? [])
            );
            $contact->tags()->sync($tagIds);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $phones
     */
    private function syncPhones(Contact $contact, array $phones): void
    {
        $contact->phones()->delete();

        $rows = [];
        foreach ($phones as $phone) {
            if (! is_array($phone)) {
                continue;
            }
            $number = trim((string) ($phone['number'] ?? ''));
            if ($number === '') {
                continue;
            }
            $rows[] = [
                'type' => trim((string) ($phone['type'] ?? 'Mobile')) ?: 'Mobile',
                'number' => $number,
                'is_primary' => (bool) ($phone['is_primary'] ?? false),
            ];
        }

        if ($rows !== [] && ! collect($rows)->contains('is_primary', true)) {
            $rows[0]['is_primary'] = true;
        }

        if ($rows !== []) {
            $contact->phones()->createMany($rows);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $emails
     */
    private function syncEmails(Contact $contact, array $emails): void
    {
        $contact->emails()->delete();

        $rows = [];
        foreach ($emails as $email) {
            if (! is_array($email)) {
                continue;
            }
            $address = mb_strtolower(trim((string) ($email['address'] ?? '')));
            if ($address === '') {
                continue;
            }
            $rows[] = [
                'type' => trim((string) ($email['type'] ?? 'Personal')) ?: 'Personal',
                'address' => $address,
                'is_primary' => (bool) ($email['is_primary'] ?? false),
            ];
        }

        if ($rows !== [] && ! collect($rows)->contains('is_primary', true)) {
            $rows[0]['is_primary'] = true;
        }

        if ($rows !== []) {
            $contact->emails()->createMany($rows);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $addresses
     */
    private function syncAddresses(Contact $contact, array $addresses): void
    {
        $contact->addresses()->delete();

        $rows = [];
        foreach ($addresses as $address) {
            if (! is_array($address)) {
                continue;
            }

            $street = trim((string) ($address['street'] ?? ''));
            $city = trim((string) ($address['city'] ?? ''));
            $state = trim((string) ($address['state'] ?? ''));
            $country = trim((string) ($address['country'] ?? ''));
            $postal = trim((string) ($address['postal_code'] ?? ''));

            if ($street === '' && $city === '' && $state === '' && $country === '' && $postal === '') {
                continue;
            }

            $rows[] = [
                'label' => trim((string) ($address['label'] ?? 'Home')) ?: 'Home',
                'street' => $street !== '' ? $street : null,
                'city' => $city !== '' ? $city : null,
                'state' => $state !== '' ? $state : null,
                'country' => $country !== '' ? $country : null,
                'postal_code' => $postal !== '' ? $postal : null,
            ];
        }

        if ($rows !== []) {
            $contact->addresses()->createMany($rows);
        }
    }

    /**
     * @param  array<int|string, mixed>  $socials
     * @param  array<int, array<string, mixed>>  $extraSocials
     */
    private function syncSocials(Contact $contact, array $socials, array $extraSocials = []): void
    {
        $contact->socials()->delete();

        $rows = [];

        if ($socials !== [] && array_is_list($socials)) {
            foreach ($socials as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $platform = trim((string) ($item['platform'] ?? ''));
                $url = trim((string) ($item['url'] ?? ''));
                if ($url === '') {
                    continue;
                }
                $rows[] = [
                    'platform' => $platform !== '' ? $platform : 'Other',
                    'url' => $url,
                ];
            }
        } else {
            foreach ($socials as $platform => $url) {
                $cleanUrl = trim((string) $url);
                if ($cleanUrl === '') {
                    continue;
                }
                $rows[] = [
                    'platform' => trim((string) $platform) ?: 'Other',
                    'url' => $cleanUrl,
                ];
            }
        }

        foreach ($extraSocials as $item) {
            if (! is_array($item)) {
                continue;
            }
            $platform = trim((string) ($item['platform'] ?? ''));
            $url = trim((string) ($item['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $rows[] = [
                'platform' => $platform !== '' ? $platform : 'Other',
                'url' => $url,
            ];
        }

        if ($rows !== []) {
            $contact->socials()->createMany($rows);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $attributes
     */
    private function syncCustomAttributes(Contact $contact, array $attributes): void
    {
        $contact->customAttributes()->delete();

        $rows = [];
        foreach ($attributes as $attr) {
            if (! is_array($attr)) {
                continue;
            }
            $name = trim((string) ($attr['name'] ?? ''));
            $value = trim((string) ($attr['value'] ?? ''));
            if ($name === '' || $value === '') {
                continue;
            }
            $rows[] = [
                'name' => $name,
                'value' => $value,
            ];
        }

        if ($rows !== []) {
            $contact->customAttributes()->createMany($rows);
        }
    }

    /**
     * @param  array<int, mixed>  $ids
     * @param  array<int, mixed>  $mixed
     * @return list<int>
     */
    private function resolveCircleIds(array $ids, array $mixed): array
    {
        $resolved = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));

        foreach ($mixed as $item) {
            if (is_numeric($item)) {
                $id = (int) $item;
                if ($id > 0) {
                    $resolved[] = $id;
                }
                continue;
            }

            $label = trim((string) $item);
            if ($label === '') {
                continue;
            }

            $circle = Circle::query()
                ->where('name', $label)
                ->orWhere('slug', $label)
                ->first();

            if ($circle !== null) {
                $resolved[] = $circle->id;
            }
        }

        return array_values(array_unique($resolved));
    }

    /**
     * @param  array<int, mixed>  $ids
     * @param  array<int, mixed>  $mixed
     * @return list<int>
     */
    private function resolveTagIds(array $ids, array $mixed): array
    {
        $resolved = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));

        foreach ($mixed as $item) {
            if (is_numeric($item)) {
                $id = (int) $item;
                if ($id > 0) {
                    $resolved[] = $id;
                }
                continue;
            }

            $name = trim((string) $item);
            if ($name === '') {
                continue;
            }

            $tag = Tag::query()
                ->where('name', $name)
                ->orWhere('slug', $name)
                ->first();

            if ($tag === null) {
                $tag = Tag::query()->create([
                    'name' => mb_substr($name, 0, 80),
                    'slug' => Tag::generateUniqueSlug($name),
                    'color' => '#072F1F',
                ]);
            }

            $resolved[] = $tag->id;
        }

        return array_values(array_unique($resolved));
    }

    private function persistEncryptedPhoto(Contact $contact, UploadedFile $photo): void
    {
        $this->deleteStoredPhotoFile($contact->photo_path);

        $path = 'contacts/photos/'.Str::uuid()->toString().'.enc';
        Storage::disk('local')->put($path, Crypt::encrypt($photo->get()));

        $contact->forceFill([
            'photo_path' => $path,
            'photo_mime' => $photo->getMimeType() ?: 'image/jpeg',
            'photo_url' => null,
        ])->save();
    }

    private function removeEncryptedPhoto(Contact $contact): void
    {
        $this->deleteStoredPhotoFile($contact->photo_path);

        $contact->forceFill([
            'photo_path' => null,
            'photo_mime' => null,
            'photo_url' => null,
        ])->save();
    }

    private function deleteStoredPhotoFile(?string $path): void
    {
        if (! empty($path) && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * @return list<int>
     */
    private function parseIntList(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        $items = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_unique(array_filter(
            array_map(static fn ($v): int => is_numeric(trim((string) $v)) ? (int) trim((string) $v) : 0, $items),
            static fn (int $v): bool => $v > 0
        )));
    }

    /**
     * @return list<string>
     */
    private function parseStringList(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        $items = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_unique(array_filter(
            array_map(static fn ($v): string => trim((string) $v), $items),
            static fn (string $v): bool => $v !== ''
        )));
    }
}
