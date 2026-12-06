<?php

namespace Tests\Feature\Api\V1;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CirclesAndTagsApiTest extends TestCase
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

    public function test_circles_and_tags_endpoints_require_unlocked_authentication(): void
    {
        $this->getJson('/api/v1/circles')->assertStatus(401)->assertJsonPath('error_code', 'UNAUTHENTICATED');
        $this->postJson('/api/v1/circles', ['name' => 'Family'])->assertStatus(401);
        $this->getJson('/api/v1/tags')->assertStatus(401)->assertJsonPath('error_code', 'UNAUTHENTICATED');
        $this->postJson('/api/v1/tags', ['name' => 'Investor'])->assertStatus(401);

        $token = $this->signInOwner();

        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        $this->withToken($token)->getJson('/api/v1/circles')->assertStatus(423)->assertJsonPath('error_code', 'SESSION_LOCKED');
        $this->withToken($token)->getJson('/api/v1/tags')->assertStatus(423)->assertJsonPath('error_code', 'SESSION_LOCKED');
    }

    public function test_circles_full_crud_search_validation_and_slug_updates(): void
    {
        $token = $this->signInOwner();

        // Create Circle (lowercase hex normalizes to uppercase, no icon field)
        $create = $this->withToken($token)->postJson('/api/v1/circles', [
            'name' => 'Close Friends',
            'color' => '#b4f105',
            'cadence_days' => 30,
            'description' => 'Inner circle friends.',
            'sort_order' => 1,
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.circle.name', 'Close Friends')
            ->assertJsonPath('data.circle.slug', 'close-friends')
            ->assertJsonPath('data.circle.color', '#B4F105')
            ->assertJsonPath('data.circle.cadence_days', 30)
            ->assertJsonMissingPath('data.circle.icon');

        $circleId = $create->json('data.circle.id');

        // Create second circle with default color
        $this->withToken($token)->postJson('/api/v1/circles', [
            'name' => 'Work Mentors',
            'cadence_days' => 90,
        ])->assertStatus(201)
            ->assertJsonPath('data.circle.color', '#072F1F');

        // Validation: duplicate name, invalid hex, invalid cadence
        $this->withToken($token)->postJson('/api/v1/circles', [
            'name' => 'Close Friends',
            'color' => 'red',
            'cadence_days' => 0,
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['name', 'color', 'cadence_days']);

        // List & Search (?q=)
        $this->withToken($token)->getJson('/api/v1/circles')
            ->assertOk()
            ->assertJsonPath('data.total', 2);

        $this->withToken($token)->getJson('/api/v1/circles?q=Mentors')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.circles.0.name', 'Work Mentors');

        // Show single
        $this->withToken($token)->getJson('/api/v1/circles/'.$circleId)
            ->assertOk()
            ->assertJsonPath('data.circle.id', $circleId);

        // Update circle & verify slug regenerates
        $this->withToken($token)->putJson('/api/v1/circles/'.$circleId, [
            'name' => 'Inner Circle',
            'color' => '#22c55e',
            'cadence_days' => 14,
            'description' => null,
        ])->assertOk()
            ->assertJsonPath('data.circle.name', 'Inner Circle')
            ->assertJsonPath('data.circle.slug', 'inner-circle')
            ->assertJsonPath('data.circle.color', '#22C55E')
            ->assertJsonPath('data.circle.cadence_days', 14)
            ->assertJsonPath('data.circle.description', null);

        // Delete circle & confirm 404 afterwards
        $this->withToken($token)->deleteJson('/api/v1/circles/'.$circleId)->assertOk();
        $this->withToken($token)->getJson('/api/v1/circles/'.$circleId)
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'NOT_FOUND');
    }

    public function test_tags_full_crud_search_color_filter_and_validation(): void
    {
        $token = $this->signInOwner();

        $create = $this->withToken($token)->postJson('/api/v1/tags', [
            'name' => 'Investor',
            'color' => '#22c55e',
            'description' => 'Angel and VC backers.',
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('data.tag.name', 'Investor')
            ->assertJsonPath('data.tag.slug', 'investor')
            ->assertJsonPath('data.tag.color', '#22C55E')
            ->assertJsonMissingPath('data.tag.style');

        $tagId = $create->json('data.tag.id');

        // Default color when omitted
        $this->withToken($token)->postJson('/api/v1/tags', [
            'name' => 'Lagos',
        ])->assertStatus(201)
            ->assertJsonPath('data.tag.color', '#072F1F');

        // Validation: duplicate name and invalid hex color
        $this->withToken($token)->postJson('/api/v1/tags', [
            'name' => 'Investor',
            'color' => 'neon',
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['name', 'color']);

        // List + ?color= + ?q=
        $this->withToken($token)->getJson('/api/v1/tags')
            ->assertOk()
            ->assertJsonPath('data.total', 2);

        $this->withToken($token)->getJson('/api/v1/tags?color='.urlencode('#072F1F'))
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.tags.0.name', 'Lagos');

        $this->withToken($token)->getJson('/api/v1/tags?q=Angel')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.tags.0.name', 'Investor');

        // Show single
        $this->withToken($token)->getJson('/api/v1/tags/'.$tagId)
            ->assertOk()
            ->assertJsonPath('data.tag.id', $tagId);

        // Update tag & verify slug regenerates
        $this->withToken($token)->patchJson('/api/v1/tags/'.$tagId, [
            'name' => 'Seed Investor',
            'color' => '#f97316',
            'description' => 'Pre-seed & seed backers.',
        ])->assertOk()
            ->assertJsonPath('data.tag.name', 'Seed Investor')
            ->assertJsonPath('data.tag.slug', 'seed-investor')
            ->assertJsonPath('data.tag.color', '#F97316');

        // Delete tag & confirm 404
        $this->withToken($token)->deleteJson('/api/v1/tags/'.$tagId)->assertOk();
        $this->withToken($token)->getJson('/api/v1/tags/'.$tagId)
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'NOT_FOUND');
    }

    public function test_circles_web_page_requires_auth_and_renders_color_picker_modals(): void
    {
        $this->get('/circles')->assertRedirect('/login');

        $token = $this->signInOwner();

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/circles')
            ->assertOk()
            ->assertSee('id="circles-page"', false)
            ->assertSee('id="circleModalForm"', false)
            ->assertSee('id="circle-color"', false)
            ->assertSee('id="tagModalForm"', false)
            ->assertSee('id="tag-color"', false)
            ->assertDontSee('id="circle-icon"', false);
    }
}
