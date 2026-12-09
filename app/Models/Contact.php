<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Contact extends Model
{
    protected $fillable = [
        'full_name',
        'nickname',
        'photo_path',
        'photo_mime',
        'photo_url',
        'gender',
        'company',
        'job_title',
        'birthday',
        'anniversary',
        'bio',
        'cadence_enabled',
        'cadence_mode',
        'cadence_days',
        'next_checkin_date',
        'next_checkin_time',
        'snoozed_until',
        'snooze_reason',
        'last_contacted_at',
        'is_favorite',
    ];

    protected $hidden = [
        'photo_path',
        'photo_mime',
        'photo_url',
    ];

    protected function casts(): array
    {
        return [
            'birthday' => 'date:Y-m-d',
            'anniversary' => 'date:Y-m-d',
            'cadence_enabled' => 'boolean',
            'cadence_days' => 'integer',
            'next_checkin_date' => 'date:Y-m-d',
            'snoozed_until' => 'date:Y-m-d',
            'last_contacted_at' => 'datetime',
            'is_favorite' => 'boolean',
        ];
    }

    public function phones(): HasMany
    {
        return $this->hasMany(ContactPhone::class)->orderByDesc('is_primary')->orderBy('id');
    }

    public function emails(): HasMany
    {
        return $this->hasMany(ContactEmail::class)->orderByDesc('is_primary')->orderBy('id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(ContactAddress::class)->orderBy('id');
    }

    public function socials(): HasMany
    {
        return $this->hasMany(ContactSocial::class)->orderBy('id');
    }

    public function customAttributes(): HasMany
    {
        return $this->hasMany(ContactCustomAttribute::class)->orderBy('id');
    }

    public function circles(): BelongsToMany
    {
        return $this->belongsToMany(Circle::class, 'circle_contact')
            ->orderBy('circles.sort_order')
            ->orderBy('circles.name');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'contact_tag')
            ->orderBy('tags.name');
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(Interaction::class)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class)
            ->orderBy('remind_date')
            ->orderBy('id');
    }

    public function checkinEmailLogs(): HasMany
    {
        return $this->hasMany(CheckinEmailLog::class)
            ->orderByDesc('sent_at')
            ->orderByDesc('id');
    }

    public function outgoingRelationships(): HasMany
    {
        return $this->hasMany(Relationship::class, 'from_contact_id')
            ->orderBy('id');
    }

    public function incomingRelationships(): HasMany
    {
        return $this->hasMany(Relationship::class, 'to_contact_id')
            ->orderBy('id');
    }

    public function photoUrl(): ?string
    {
        if (! empty($this->attributes['photo_url'])) {
            return (string) $this->attributes['photo_url'];
        }

        if (empty($this->photo_path)) {
            return null;
        }

        return '/api/v1/contacts/'.$this->id.'/photo';
    }

    public function effectiveCadenceDays(): ?int
    {
        if (! $this->cadence_enabled) {
            return null;
        }

        if ($this->cadence_days !== null) {
            return (int) $this->cadence_days;
        }

        $circleCadences = $this->circles
            ->pluck('cadence_days')
            ->filter(static fn ($days): bool => $days !== null && (int) $days > 0)
            ->map(static fn ($days): int => (int) $days);

        return $circleCadences->isNotEmpty() ? $circleCadences->min() : null;
    }

    /**
     * Lead window (in days) before a contact's next check-in date is considered "due soon".
     */
    public function dueSoonWindowDays(): int
    {
        $cadenceDays = $this->effectiveCadenceDays();
        if ($cadenceDays === null || $cadenceDays <= 0 || $cadenceDays >= 8) {
            return 7;
        }

        if ($cadenceDays <= 1) {
            return 0;
        }

        return min(2, max(1, (int) floor($cadenceDays / 3)));
    }

    /**
     * Resolve the contact's effective next check-in due date from explicit date or cadence baseline.
     */
    public function effectiveNextCheckinDate(): ?Carbon
    {
        if (! $this->cadence_enabled) {
            return null;
        }

        if ($this->next_checkin_date !== null) {
            return $this->next_checkin_date->copy()->startOfDay();
        }

        $days = $this->effectiveCadenceDays();
        if ($days === null || $days <= 0) {
            return null;
        }

        $baseline = $this->last_contacted_at ?? $this->created_at;
        if ($baseline === null) {
            return null;
        }

        return $baseline->copy()->startOfDay()->addDays($days);
    }

    public function effectiveCheckinTime(): string
    {
        if (
            is_string($this->next_checkin_time)
            && preg_match('/^\d{2}:\d{2}$/', trim($this->next_checkin_time)) === 1
        ) {
            return trim($this->next_checkin_time);
        }

        $default = trim((string) config('ppn.checkins.default_time', '10:00'));

        return preg_match('/^\d{2}:\d{2}$/', $default) === 1 ? $default : '10:00';
    }

    public function effectiveNextCheckinAt(): ?Carbon
    {
        $date = $this->effectiveNextCheckinDate();
        if ($date === null) {
            return null;
        }

        $timezone = (string) config('app.timezone', 'UTC');

        return Carbon::createFromFormat(
            'Y-m-d H:i',
            $date->toDateString().' '.$this->effectiveCheckinTime(),
            $timezone
        ) ?: null;
    }

    /**
     * @return array{tel: ?string, mailto: ?string, whatsapp: ?string, maps: ?string}
     */
    public function quickActions(): array
    {
        /** @var ContactPhone|null $primaryPhone */
        $primaryPhone = $this->phones->firstWhere('is_primary', true) ?? $this->phones->first();

        /** @var ContactPhone|null $whatsappPhone */
        $whatsappPhone = $this->phones->first(
            static fn (ContactPhone $phone): bool => strtolower($phone->type) === 'whatsapp'
        ) ?? $this->phones->first(
            static fn (ContactPhone $phone): bool => strtolower($phone->type) === 'mobile'
        );

        /** @var ContactEmail|null $primaryEmail */
        $primaryEmail = $this->emails->firstWhere('is_primary', true) ?? $this->emails->first();

        $mapUrl = null;
        foreach ($this->addresses as $address) {
            $candidate = $address->mapUrl();
            if ($candidate !== null) {
                $mapUrl = $candidate;
                break;
            }
        }

        return [
            'tel' => $primaryPhone?->telUrl(),
            'mailto' => $primaryEmail?->mailtoUrl(),
            'whatsapp' => $whatsappPhone?->whatsappUrl(),
            'maps' => $mapUrl,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'nickname' => $this->nickname,
            'photo_url' => $this->photoUrl(),
            'gender' => $this->gender,
            'company' => $this->company,
            'job_title' => $this->job_title,
            'birthday' => $this->birthday?->format('Y-m-d'),
            'anniversary' => $this->anniversary?->format('Y-m-d'),
            'bio' => $this->bio,
            'cadence_enabled' => (bool) $this->cadence_enabled,
            'cadence_mode' => $this->cadence_mode,
            'cadence_days' => $this->cadence_days,
            'effective_cadence_days' => $this->effectiveCadenceDays(),
            'next_checkin_date' => $this->next_checkin_date?->format('Y-m-d'),
            'next_checkin_time' => $this->next_checkin_time,
            'effective_checkin_time' => $this->effectiveCheckinTime(),
            'snoozed_until' => $this->snoozed_until?->format('Y-m-d'),
            'snooze_reason' => $this->snooze_reason,
            'last_contacted_at' => $this->last_contacted_at?->toIso8601String(),
            'is_favorite' => (bool) $this->is_favorite,
            'quick_actions' => $this->quickActions(),
            'phones' => $this->phones->map(static fn (ContactPhone $p): array => $p->toApiArray())->values()->all(),
            'emails' => $this->emails->map(static fn (ContactEmail $e): array => $e->toApiArray())->values()->all(),
            'addresses' => $this->addresses->map(static fn (ContactAddress $a): array => $a->toApiArray())->values()->all(),
            'socials' => $this->socials->map(static fn (ContactSocial $s): array => $s->toApiArray())->values()->all(),
            'custom_attributes' => $this->customAttributes->map(static fn (ContactCustomAttribute $c): array => $c->toApiArray())->values()->all(),
            'circles' => $this->circles->map(static fn (Circle $circle): array => [
                'id' => $circle->id,
                'name' => $circle->name,
                'slug' => $circle->slug,
                'color' => $circle->color,
                'cadence_days' => $circle->cadence_days,
            ])->values()->all(),
            'tags' => $this->tags->map(static fn (Tag $tag): array => [
                'id' => $tag->id,
                'name' => $tag->name,
                'slug' => $tag->slug,
                'color' => $tag->color,
            ])->values()->all(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toSummaryArray(): array
    {
        /** @var ContactPhone|null $primaryPhone */
        $primaryPhone = $this->phones->firstWhere('is_primary', true) ?? $this->phones->first();
        /** @var ContactEmail|null $primaryEmail */
        $primaryEmail = $this->emails->firstWhere('is_primary', true) ?? $this->emails->first();
        /** @var ContactAddress|null $firstAddress */
        $firstAddress = $this->addresses->first();

        $location = null;
        if ($firstAddress !== null) {
            $cityCountry = array_filter([$firstAddress->city, $firstAddress->country]);
            $location = $cityCountry !== [] ? implode(', ', $cityCountry) : ($firstAddress->formatted() ?: null);
        }

        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'nickname' => $this->nickname,
            'photo_url' => $this->photoUrl(),
            'company' => $this->company,
            'job_title' => $this->job_title,
            'primary_phone' => $primaryPhone?->number,
            'primary_email' => $primaryEmail?->address,
            'location' => $location,
            'is_favorite' => (bool) $this->is_favorite,
            'circles' => $this->circles->map(static fn (Circle $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'color' => $c->color,
            ])->values()->all(),
            'tags' => $this->tags->map(static fn (Tag $t): array => [
                'id' => $t->id,
                'name' => $t->name,
                'slug' => $t->slug,
                'color' => $t->color,
            ])->values()->all(),
        ];
    }
}
