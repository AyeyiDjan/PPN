<?php

namespace Tests\Feature\Api\V1;

use App\Models\ApiToken;
use App\Models\User;
use App\Notifications\ApiResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'Owner#StrongPassword123';

    private function createOwner(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Sylvester Eredire',
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
            'session_timeout_minutes' => 30,
        ], $overrides));
    }

    public function test_health_endpoint_returns_success_envelope(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonStructure([
                'status',
                'message',
                'data' => ['app', 'version', 'timestamp'],
            ])
            ->assertJsonPath('status', 'success');
    }

    public function test_public_registration_and_two_factor_routes_are_disabled(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Intruder',
            'email' => 'intruder@example.com',
            'password' => self::STRONG_PASSWORD,
        ])->assertStatus(404)
            ->assertJsonPath('error_code', 'NOT_FOUND');

        $this->postJson('/api/v1/auth/2fa/setup', [])
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'NOT_FOUND');

        $this->postJson('/api/v1/auth/2fa/verify', [])
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'NOT_FOUND');
    }

    public function test_owner_can_login_fetch_profile_and_logout(): void
    {
        $owner = $this->createOwner();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => 'WrongPassword123!',
        ])->assertStatus(401)
            ->assertJsonPath('error_code', 'INVALID_CREDENTIALS');

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'OWNER@ppn.local',
            'password' => self::STRONG_PASSWORD,
            'device_name' => 'Desktop Chrome',
        ]);

        $login->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.user.email', 'owner@ppn.local')
            ->assertJsonPath('data.session.name', 'Desktop Chrome')
            ->assertJsonMissingPath('data.requires_two_factor')
            ->assertJsonMissingPath('data.user.two_factor_enabled');

        $token = $login->json('data.token');
        $this->assertNotEmpty($token);

        $owner->refresh();
        $this->assertNotNull($owner->last_login_at);

        $this->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'owner@ppn.local')
            ->assertJsonPath('data.session.is_current', true);

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');
    }

    public function test_lock_blocks_protected_routes_until_unlocked_with_password(): void
    {
        $this->createOwner();

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
        ])->json('data.token');

        $this->withToken($token)
            ->postJson('/api/v1/auth/lock')
            ->assertOk()
            ->assertJsonPath('data.session.is_locked', true);

        // /me remains accessible while locked so UI knows lock state
        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.session.is_locked', true);

        // Protected endpoints return 423 SESSION_LOCKED
        $this->withToken($token)
            ->getJson('/api/v1/auth/sessions')
            ->assertStatus(423)
            ->assertJsonPath('error_code', 'SESSION_LOCKED');

        // Wrong password fails unlock
        $this->withToken($token)
            ->postJson('/api/v1/auth/unlock', ['password' => 'Wrong#Password1'])
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'INVALID_CREDENTIALS');

        // Correct password unlocks
        $this->withToken($token)
            ->postJson('/api/v1/auth/unlock', ['password' => self::STRONG_PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.session.is_locked', false);

        $this->withToken($token)
            ->getJson('/api/v1/auth/sessions')
            ->assertOk();
    }

    public function test_configurable_idle_timeout_and_hard_token_expiration_are_enforced(): void
    {
        $owner = $this->createOwner();

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
        ])->json('data.token');

        // Out-of-range rejected
        $this->withToken($token)
            ->putJson('/api/v1/auth/session-timeout', ['session_timeout_minutes' => 2])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');

        // Update timeout to 15 minutes
        $this->withToken($token)
            ->putJson('/api/v1/auth/session-timeout', ['session_timeout_minutes' => 15])
            ->assertOk()
            ->assertJsonPath('data.user.session_timeout_minutes', 15);

        // Travel 16 minutes -> idle timeout
        $this->travel(16)->minutes();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'SESSION_TIMEOUT');

        // Test hard token expiration
        $this->travelBack();
        $issued = ApiToken::issue($owner, 'Short', false, '127.0.0.1', null, now()->addMinutes(5));
        $this->travel(6)->minutes();

        $this->withToken($issued['plain_text_token'])
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'TOKEN_EXPIRED');
    }

    public function test_profile_and_password_updates_enforce_policy_and_revoke_other_sessions(): void
    {
        $this->createOwner();

        $tokenA = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
            'device_name' => 'Device A',
        ])->json('data.token');

        $tokenB = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
            'device_name' => 'Device B',
        ])->json('data.token');

        // Changing email requires current_password
        $this->withToken($tokenA)
            ->putJson('/api/v1/auth/profile', [
                'name' => 'Sylvester E.',
                'email' => 'new@ppn.local',
            ])->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');

        $this->withToken($tokenA)
            ->putJson('/api/v1/auth/profile', [
                'name' => 'Sylvester E.',
                'email' => 'new@ppn.local',
                'current_password' => self::STRONG_PASSWORD,
            ])->assertOk()
            ->assertJsonPath('data.user.email', 'new@ppn.local');

        // Weak password rejected
        $this->withToken($tokenA)
            ->putJson('/api/v1/auth/password', [
                'current_password' => self::STRONG_PASSWORD,
                'password' => 'weakpass',
                'password_confirmation' => 'weakpass',
            ])->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');

        // Valid strong password revokes Device B
        $newPassword = 'BrandNew#StrongPassword99';
        $this->withToken($tokenA)
            ->putJson('/api/v1/auth/password', [
                'current_password' => self::STRONG_PASSWORD,
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])->assertOk()
            ->assertJsonPath('data.revoked_other_sessions', 1);

        $this->withToken($tokenA)->getJson('/api/v1/auth/me')->assertOk();
        $this->withToken($tokenB)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_session_listing_revocation_and_logout_all(): void
    {
        $this->createOwner();

        $token1 = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
            'device_name' => 'Phone',
        ])->json('data.token');

        $login2 = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
            'device_name' => 'Laptop',
        ]);
        $token2 = $login2->json('data.token');
        $session2Id = $login2->json('data.session.id');

        $token3 = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
            'device_name' => 'Tablet',
        ])->json('data.token');

        $this->withToken($token1)
            ->getJson('/api/v1/auth/sessions')
            ->assertOk()
            ->assertJsonCount(3, 'data.sessions');

        $this->withToken($token1)
            ->deleteJson('/api/v1/auth/sessions/'.$session2Id)
            ->assertOk();

        $this->withToken($token2)->getJson('/api/v1/auth/me')->assertStatus(401);

        $this->withToken($token1)
            ->deleteJson('/api/v1/auth/sessions/999999')
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'NOT_FOUND');

        $this->withToken($token1)
            ->postJson('/api/v1/auth/logout-all', ['keep_current' => true])
            ->assertOk()
            ->assertJsonPath('data.revoked_count', 1);

        $this->withToken($token3)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->withToken($token1)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_forgot_and_reset_password_flow_revokes_existing_tokens(): void
    {
        Notification::fake();
        $owner = $this->createOwner();

        $existingToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
        ])->json('data.token');

        // Unknown email still returns generic 200
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'owner@ppn.local'])
            ->assertOk();

        $resetToken = null;
        Notification::assertSentTo(
            $owner,
            ApiResetPasswordNotification::class,
            function (ApiResetPasswordNotification $notification) use (&$resetToken): bool {
                $resetToken = $notification->token;

                return true;
            }
        );

        $this->assertNotEmpty($resetToken);

        $newPassword = 'Reset#StrongPassword2026';
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'owner@ppn.local',
            'token' => $resetToken,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertOk();

        // Previous token revoked
        $this->withToken($existingToken)->getJson('/api/v1/auth/me')->assertStatus(401);

        // Login with new password succeeds
        $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => $newPassword,
        ])->assertOk();
    }

    public function test_login_rate_limiting_returns_429_after_five_attempts(): void
    {
        $this->createOwner();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'owner@ppn.local',
                'password' => 'WrongPassword123!',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => 'WrongPassword123!',
        ])->assertStatus(429)
            ->assertJsonPath('error_code', 'RATE_LIMITED');
    }

    public function test_set_owner_command_enforces_single_user_lockdown_and_resets_tokens(): void
    {
        $owner = $this->createOwner();
        User::factory()->create(['email' => 'stray@example.com']);
        ApiToken::issue($owner, 'Old Device');

        $this->artisan('ppn:set-owner', [
            '--name' => 'Custom Owner',
            '--email' => 'custom@mydomain.com',
            '--password' => 'Custom#StrongPassword77',
        ])->assertExitCode(0);

        $this->assertSame(1, User::query()->count());
        $this->assertSame(0, ApiToken::query()->count());

        $updatedOwner = User::query()->first();
        $this->assertSame('Custom Owner', $updatedOwner->name);
        $this->assertSame('custom@mydomain.com', $updatedOwner->email);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'custom@mydomain.com',
            'password' => 'Custom#StrongPassword77',
        ])->assertOk();
    }

    public function test_web_dashboard_and_app_pages_require_authentication(): void
    {
        $this->createOwner();

        foreach (['/', '/contacts', '/circles', '/lock'] as $path) {
            $this->get($path)->assertRedirect('/login');
        }

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
        ]);

        $login->assertOk()
            ->assertCookie(ApiToken::COOKIE_NAME)
            ->assertCookie(ApiToken::CSRF_COOKIE_NAME);

        $cookieValue = $login->json('data.token');
        $csrfValue = ApiToken::csrfTokenFor($cookieValue);

        // Authenticated cookie grants dashboard access with no-store cache headers
        $dashboard = $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $cookieValue)
            ->get('/');
        $dashboard->assertOk();
        $this->assertStringContainsString('no-store', (string) $dashboard->headers->get('Cache-Control'));

        // Authenticated user visiting /login is redirected to /
        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $cookieValue)
            ->get('/login')
            ->assertRedirect('/');

        // Locking session redirects / to /lock while allowing /lock
        $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $cookieValue)
            ->withHeader(ApiToken::CSRF_HEADER_NAME, $csrfValue)
            ->postJson('/api/v1/auth/lock')
            ->assertOk();

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $cookieValue)
            ->get('/')
            ->assertRedirect('/lock');

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $cookieValue)
            ->get('/lock')
            ->assertOk();

        // Unlocking restores dashboard access
        $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $cookieValue)
            ->withHeader(ApiToken::CSRF_HEADER_NAME, $csrfValue)
            ->postJson('/api/v1/auth/unlock', ['password' => self::STRONG_PASSWORD])
            ->assertOk();

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $cookieValue)
            ->get('/')
            ->assertOk();

        // Idle timeout redirects back to /login
        $this->travel(31)->minutes();
        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $cookieValue)
            ->get('/')
            ->assertRedirect('/login');

        // Logging out revokes cookie and blocks dashboard
        $this->travelBack();
        $freshToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
        ])->json('data.token');

        $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $freshToken)
            ->withHeader(ApiToken::CSRF_HEADER_NAME, ApiToken::csrfTokenFor($freshToken))
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertCookieExpired(ApiToken::COOKIE_NAME)
            ->assertCookieExpired(ApiToken::CSRF_COOKIE_NAME);

        $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $freshToken)
            ->get('/')
            ->assertRedirect('/login');
    }

    public function test_remember_me_sets_persistent_cookie_and_survives_idle_timeout(): void
    {
        $this->createOwner();

        // Non-remembered login sets a browser-session cookie (expires = 0)
        $sessionLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
            'remember' => false,
        ])->assertOk();

        $sessionCookie = $sessionLogin->getCookie(ApiToken::COOKIE_NAME, false);
        $this->assertNotNull($sessionCookie);
        $this->assertSame(0, $sessionCookie->getExpiresTime());

        // Remembered login sets a 30-day persistent cookie and survives past idle timeout
        $rememberLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
            'remember' => true,
        ])->assertOk();

        $rememberCookie = $rememberLogin->getCookie(ApiToken::COOKIE_NAME, false);
        $this->assertNotNull($rememberCookie);
        $this->assertGreaterThan(now()->timestamp, $rememberCookie->getExpiresTime());

        $rememberToken = $rememberLogin->json('data.token');

        // Advance past the 30-minute idle timeout -> remembered session remains valid
        $this->travel(2)->hours();

        $this->withToken($rememberToken)->getJson('/api/v1/auth/me')->assertOk();
        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $rememberToken)
            ->get('/')
            ->assertOk();

        // Advance past the 30-day remember lifetime -> expires cleanly
        $this->travel(31)->days();

        $this->withToken($rememberToken)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'TOKEN_EXPIRED');

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $rememberToken)
            ->get('/')
            ->assertRedirect('/login');
    }
}
