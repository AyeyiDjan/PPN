<?php

namespace Tests\Feature\Api\V1;

use App\Models\ApiToken;
use App\Models\Circle;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Relationship;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalSearchApiTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'Owner#StrongPassword123';

    private function signInOwner(): string
    {
        User::factory()->create([
            'name' => 'Sylvester Eredire',
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
        ]);

        return $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
        ])->json('data.token');
    }

    public function test_global_search_requires_unlocked_authentication(): void
    {
        $this->getJson('/api/v1/search?q=Lagos')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');

        $token = $this->signInOwner();
        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        $this->withToken($token)->getJson('/api/v1/search?q=Lagos')
            ->assertStatus(423)
            ->assertJsonPath('error_code', 'SESSION_LOCKED');
    }

    public function test_global_search_matches_across_all_seven_domains_and_supports_group_filter(): void
    {
        $token = $this->signInOwner();

        $circle = Circle::query()->create([
            'name' => 'Lagos Founders',
            'slug' => 'lagos-founders',
            'color' => '#22C55E',
            'cadence_days' => 30,
            'description' => 'Tech founders in Lagos.',
        ]);

        $tag = Tag::query()->create([
            'name' => 'Lagos',
            'slug' => 'lagos',
            'color' => '#F97316',
            'description' => 'Based in or visiting Lagos.',
        ]);

        $ada = Contact::query()->create([
            'full_name' => 'Adaeze Okafor',
            'nickname' => 'Ada',
            'company' => 'Paystack Partners',
            'job_title' => 'Product Lead',
            'bio' => 'Met at Lagos Founders Dinner.',
            'is_favorite' => true,
        ]);
        $ada->addresses()->create([
            'label' => 'Home',
            'street' => '14 Adeola Odeku',
            'city' => 'Lagos',
            'country' => 'Nigeria',
        ]);
        $ada->customAttributes()->create([
            'name' => 'Favorite City',
            'value' => 'Lagos Island',
        ]);
        $ada->circles()->sync([$circle->id]);
        $ada->tags()->sync([$tag->id]);

        $chidi = Contact::query()->create([
            'full_name' => 'Chidi Nwosu',
            'company' => 'Foster Studio',
        ]);

        Interaction::query()->create([
            'contact_id' => $ada->id,
            'type' => 'Meeting',
            'occurred_at' => now(),
            'summary' => 'Lagos strategy coffee',
            'notes' => 'Discussed product roadmap in Victoria Island.',
        ]);

        Relationship::query()->create([
            'is_owner_link' => false,
            'from_contact_id' => $ada->id,
            'to_contact_id' => $chidi->id,
            'category' => 'Professional',
            'label' => 'Co-Founder',
            'reciprocal' => 'Co-Founder',
            'note' => 'Met in Lagos.',
        ]);

        // Search "Lagos" across all 7 domains
        $resp = $this->withToken($token)->getJson('/api/v1/search?q=Lagos');
        $resp->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.query', 'Lagos')
            ->assertJsonPath('data.is_empty_query', false)
            ->assertJsonPath('data.counts.people', 1)
            ->assertJsonPath('data.counts.interactions', 1)
            ->assertJsonPath('data.counts.circles', 1)
            ->assertJsonPath('data.counts.tags', 1)
            ->assertJsonPath('data.counts.places', 1)
            ->assertJsonPath('data.counts.relationships', 1)
            ->assertJsonPath('data.counts.attributes', 1)
            ->assertJsonPath('data.total', 7)
            ->assertJsonPath('data.results.people.0.full_name', 'Adaeze Okafor')
            ->assertJsonPath('data.results.interactions.0.summary', 'Lagos strategy coffee')
            ->assertJsonPath('data.results.circles.0.name', 'Lagos Founders')
            ->assertJsonPath('data.results.tags.0.name', 'Lagos')
            ->assertJsonPath('data.results.places.0.city', 'Lagos')
            ->assertJsonPath('data.results.relationships.0.label', 'Co-Founder')
            ->assertJsonPath('data.results.attributes.0.value', 'Lagos Island');

        // Filter by group=interactions still returns all counts but only hydrates interactions
        $groupResp = $this->withToken($token)->getJson('/api/v1/search?q=Lagos&group=interactions');
        $groupResp->assertOk()
            ->assertJsonPath('data.group', 'interactions')
            ->assertJsonPath('data.counts.people', 1)
            ->assertJsonPath('data.counts.interactions', 1)
            ->assertJsonCount(0, 'data.results.people')
            ->assertJsonCount(1, 'data.results.interactions');

        // Empty query returns quick browse snapshot
        $emptyResp = $this->withToken($token)->getJson('/api/v1/search');
        $emptyResp->assertOk()
            ->assertJsonPath('data.is_empty_query', true)
            ->assertJsonCount(2, 'data.results.people')
            ->assertJsonCount(1, 'data.results.interactions');
    }

    public function test_search_web_page_requires_auth_and_renders_search_interface(): void
    {
        $this->get('/search?q=Lagos')->assertRedirect('/login');

        $token = $this->signInOwner();

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/search?q=Lagos')
            ->assertOk()
            ->assertSee('id="global-search-page"', false)
            ->assertSee('id="global-search-page-input"', false)
            ->assertSee('id="search-group-tabs"', false)
            ->assertSee('data-search-endpoint="/api/v1/search"', false)
            ->assertDontSee('id="ppn-search-data"', false);
    }
}
