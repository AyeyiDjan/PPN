<?php

namespace Tests\Feature\Api\V1;

use App\Models\ApiToken;
use App\Models\Contact;
use App\Services\OwnerProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'MyPrivate!Network#2026';

    private function signInOwner(): string
    {
        app(OwnerProvisioner::class)->provision(
            'Sylvester Eredire',
            'owner@ppn.local',
            self::STRONG_PASSWORD
        );

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
        ]);

        return (string) $response->json('data.token');
    }

    private function fakePngUpload(string $filename = 'avatar.png'): UploadedFile
    {
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        );

        return UploadedFile::fake()->createWithContent($filename, $pngBytes);
    }

    public function test_unlock_endpoint_is_rate_limited_after_five_attempts(): void
    {
        $token = $this->signInOwner();
        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        for ($i = 0; $i < 5; $i++) {
            $this->withToken($token)
                ->postJson('/api/v1/auth/unlock', ['password' => 'Wrong#Password1'])
                ->assertStatus(401);
        }

        $this->withToken($token)
            ->postJson('/api/v1/auth/unlock', ['password' => self::STRONG_PASSWORD])
            ->assertStatus(429)
            ->assertJsonPath('error_code', 'RATE_LIMITED');
    }

    public function test_cookie_authenticated_api_mutations_require_bound_csrf_and_same_origin(): void
    {
        $token = $this->signInOwner();
        $validCsrf = ApiToken::csrfTokenFor($token);

        // GET remains allowed with cookie only
        $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->getJson('/api/v1/contacts')
            ->assertOk();

        // POST/PUT/PATCH/DELETE via cookie without X-PPN-CSRF are rejected
        $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->postJson('/api/v1/tags', ['name' => 'NoCsrf'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'CSRF_REJECTED');

        // Wrong X-PPN-CSRF is rejected
        $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->withHeader(ApiToken::CSRF_HEADER_NAME, 'invalid-csrf-token')
            ->postJson('/api/v1/tags', ['name' => 'BadCsrf'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'CSRF_REJECTED');

        // Cross-site Origin is rejected even if CSRF token matches
        $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->withHeaders([
                ApiToken::CSRF_HEADER_NAME => $validCsrf,
                'Origin' => 'https://evil.example',
            ])
            ->postJson('/api/v1/tags', ['name' => 'EvilOrigin'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'CSRF_REJECTED');

        // Cross-site Sec-Fetch-Site is rejected even if CSRF token matches
        $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->withHeaders([
                ApiToken::CSRF_HEADER_NAME => $validCsrf,
                'Sec-Fetch-Site' => 'cross-site',
            ])
            ->postJson('/api/v1/tags', ['name' => 'CrossSite'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'CSRF_REJECTED');

        // Valid cookie + valid X-PPN-CSRF + same-origin succeeds across POST/PATCH/DELETE
        $created = $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->withHeaders([
                ApiToken::CSRF_HEADER_NAME => $validCsrf,
                'Origin' => 'http://localhost',
                'Sec-Fetch-Site' => 'same-origin',
            ])
            ->postJson('/api/v1/tags', ['name' => 'CsrfVerified'])
            ->assertStatus(201);

        $tagId = $created->json('data.tag.id');

        $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->withHeader(ApiToken::CSRF_HEADER_NAME, $validCsrf)
            ->patchJson('/api/v1/tags/'.$tagId, ['name' => 'CsrfUpdated'])
            ->assertOk();

        $this->withCredentials()
            ->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->withHeader(ApiToken::CSRF_HEADER_NAME, $validCsrf)
            ->deleteJson('/api/v1/tags/'.$tagId)
            ->assertOk();

        // Bearer header clients do not need X-PPN-CSRF
        $this->withToken($token)
            ->postJson('/api/v1/tags', ['name' => 'BearerClient'])
            ->assertStatus(201);
    }

    public function test_web_middleware_backfills_csrf_cookie_when_missing(): void
    {
        $token = $this->signInOwner();

        $response = $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/')
            ->assertOk()
            ->assertCookie(ApiToken::CSRF_COOKIE_NAME);

        $cookie = $response->getCookie(ApiToken::CSRF_COOKIE_NAME, false);
        $this->assertNotNull($cookie);
        $this->assertSame(ApiToken::csrfTokenFor($token), $cookie->getValue());
        $this->assertFalse($cookie->isHttpOnly());
    }

    public function test_security_headers_are_applied_to_web_api_and_photo_responses(): void
    {
        Storage::fake('local');
        $token = $this->signInOwner();

        $apiResponse = $this->withToken($token)
            ->getJson('/api/v1/contacts')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

        $this->assertStringContainsString('no-store', strtolower((string) $apiResponse->headers->get('Cache-Control')));

        $contact = Contact::query()->create(['full_name' => 'Photo Security Test']);
        $this->withToken($token)
            ->post('/api/v1/contacts/'.$contact->id.'/photo', [
                'photo' => $this->fakePngUpload('avatar.png'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $photoResponse = $this->withToken($token)
            ->get('/api/v1/contacts/'.$contact->id.'/photo')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'image/png');

        $this->assertStringContainsString('no-store', strtolower((string) $photoResponse->headers->get('Cache-Control')));
    }

    public function test_dangerous_uri_schemes_in_social_links_are_rejected(): void
    {
        $token = $this->signInOwner();

        $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => 'XSS Probe',
            'socials' => [
                'website' => 'javascript:alert(1)',
            ],
            'extra_socials' => [
                ['platform' => 'Blog', 'url' => 'data:text/html,<script>alert(1)</script>'],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['socials.website', 'extra_socials.0.url']);
    }
}
