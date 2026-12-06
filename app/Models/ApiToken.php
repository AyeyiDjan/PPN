<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

class ApiToken extends Model
{
    public const COOKIE_NAME = 'ppn_access_token';
    public const CSRF_COOKIE_NAME = 'ppn_csrf_token';
    public const CSRF_HEADER_NAME = 'X-PPN-CSRF';

    protected $fillable = [
        'user_id',
        'name',
        'token',
        'abilities',
        'ip_address',
        'user_agent',
        'remember',
        'is_locked',
        'locked_at',
        'last_used_at',
        'expires_at',
    ];

    protected $hidden = [
        'token',
    ];

    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'remember' => 'boolean',
            'is_locked' => 'boolean',
            'locked_at' => 'datetime',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lte(now());
    }

    public function isIdleTimedOut(int $timeoutMinutes): bool
    {
        if ($timeoutMinutes <= 0) {
            return false;
        }

        $reference = $this->last_used_at ?? $this->created_at;
        if ($reference === null) {
            return false;
        }

        return $reference->copy()->addMinutes($timeoutMinutes)->lte(now());
    }

    /**
     * Issue a new API token and return both the persisted model and the plain-text bearer string.
     *
     * @return array{model: self, plain_text_token: string}
     */
    public static function issue(
        User $user,
        string $name = 'API Client',
        bool $remember = false,
        ?string $ip = null,
        ?string $userAgent = null,
        ?CarbonInterface $expiresAt = null
    ): array {
        $plainSecret = bin2hex(random_bytes(32));

        $model = self::query()->create([
            'user_id' => $user->id,
            'name' => mb_substr($name, 0, 100),
            'token' => hash('sha256', $plainSecret),
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'remember' => $remember,
            'is_locked' => false,
            'last_used_at' => now(),
            'expires_at' => $expiresAt,
        ]);

        return [
            'model' => $model,
            'plain_text_token' => $model->id.'|'.$plainSecret,
        ];
    }

    /**
     * Issue a full access session token and record owner login metadata.
     *
     * @return array<string, mixed>
     */
    public static function issueAccessSession(User $user, string $deviceName, bool $remember, Request $request): array
    {
        $expiresAt = $remember
            ? now()->addDays((int) config('ppn.auth.remember_ttl_days', 30))
            : now()->addHours((int) config('ppn.auth.token_ttl_hours', 24));

        $issued = self::issue(
            $user,
            $deviceName,
            $remember,
            $request->ip(),
            $request->userAgent(),
            $expiresAt
        );

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        return [
            'token' => $issued['plain_text_token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['model']->expires_at->toIso8601String(),
            'session' => $issued['model']->toSessionArray($issued['model']->id),
            'user' => $user->fresh()->toApiArray(),
        ];
    }

    public static function cookieSecureFlag(): bool
    {
        $configured = config('session.secure');

        return $configured !== null ? (bool) $configured : app()->environment('production');
    }

    public static function csrfTokenFor(string $plainTextToken): string
    {
        return hash_hmac('sha256', $plainTextToken, (string) config('app.key'));
    }

    public static function makeAuthCookie(string $plainTextToken, bool $remember = false): Cookie
    {
        $minutes = $remember
            ? (int) config('ppn.auth.remember_ttl_days', 30) * 1440
            : 0;

        return cookie(
            self::COOKIE_NAME,
            $plainTextToken,
            $minutes,
            '/',
            config('session.domain'),
            self::cookieSecureFlag(),
            true,
            false,
            'lax'
        );
    }

    public static function makeCsrfCookie(string $plainTextToken, bool $remember = false): Cookie
    {
        $minutes = $remember
            ? (int) config('ppn.auth.remember_ttl_days', 30) * 1440
            : 0;

        return cookie(
            self::CSRF_COOKIE_NAME,
            self::csrfTokenFor($plainTextToken),
            $minutes,
            '/',
            config('session.domain'),
            self::cookieSecureFlag(),
            false,
            false,
            'lax'
        );
    }

    public static function forgetAuthCookie(): Cookie
    {
        return cookie()->forget(self::COOKIE_NAME, '/', config('session.domain'));
    }

    public static function forgetCsrfCookie(): Cookie
    {
        return cookie()->forget(self::CSRF_COOKIE_NAME, '/', config('session.domain'));
    }

    public static function findValidToken(string $bearerToken): ?self
    {
        if (! str_contains($bearerToken, '|')) {
            return null;
        }

        [$idPart, $plainSecret] = explode('|', $bearerToken, 2);
        if ($idPart === '' || $plainSecret === '' || ! ctype_digit($idPart)) {
            return null;
        }

        $record = self::query()
            ->with('user')
            ->where('id', (int) $idPart)
            ->first();

        if ($record === null || $record->user === null) {
            return null;
        }

        if (! hash_equals($record->token, hash('sha256', $plainSecret))) {
            return null;
        }

        return $record;
    }

    /**
     * Resolve a raw token string into an active (non-expired, non-timed-out) ApiToken.
     *
     * @return array{token: ?self, reason: ?string}
     */
    public static function resolveActiveToken(string $rawToken): array
    {
        if ($rawToken === '') {
            return ['token' => null, 'reason' => 'UNAUTHENTICATED'];
        }

        $apiToken = self::findValidToken($rawToken);
        if ($apiToken === null) {
            return ['token' => null, 'reason' => 'UNAUTHENTICATED'];
        }

        if ($apiToken->isExpired()) {
            $apiToken->delete();

            return ['token' => null, 'reason' => 'TOKEN_EXPIRED'];
        }

        if (! $apiToken->remember) {
            $timeoutMinutes = (int) ($apiToken->user->session_timeout_minutes ?? config('ppn.auth.session_timeout_minutes', 30));
            if ($apiToken->isIdleTimedOut($timeoutMinutes)) {
                $apiToken->delete();

                return ['token' => null, 'reason' => 'SESSION_TIMEOUT'];
            }
        }

        return ['token' => $apiToken, 'reason' => null];
    }

    /**
     * @return array<string, mixed>
     */
    public function toSessionArray(?int $currentTokenId = null): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'remember' => $this->remember,
            'is_locked' => $this->is_locked,
            'locked_at' => $this->locked_at?->toIso8601String(),
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'is_current' => $currentTokenId !== null && $this->id === $currentTokenId,
        ];
    }
}
