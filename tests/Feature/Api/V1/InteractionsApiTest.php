<?php

namespace Tests\Feature\Api\V1;

use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\Interaction;
use App\Services\OwnerProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InteractionsApiTest extends TestCase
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

    public function test_interactions_endpoints_require_unlocked_authentication(): void
    {
        $this->getJson('/api/v1/interactions')->assertStatus(401);
        $this->postJson('/api/v1/interactions', [])->assertStatus(401);

        $token = $this->signInOwner();
        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        $this->withToken($token)->getJson('/api/v1/interactions')->assertStatus(423);
    }

    public function test_owner_can_log_view_update_and_delete_interactions_with_last_contacted_sync(): void
    {
        $token = $this->signInOwner();

        $contact = Contact::query()->create([
            'full_name' => 'Adaeze Okafor',
            'company' => 'Paystack Partners',
        ]);

        $this->assertNull($contact->last_contacted_at);

        // Log first interaction
        $first = $this->withToken($token)->postJson('/api/v1/interactions', [
            'contact_id' => $contact->id,
            'type' => 'Call',
            'occurred_at' => '2026-12-01 09:30',
            'summary' => 'Intro call',
            'notes' => 'Caught up on Lagos fintech ecosystem.',
        ]);

        $first->assertStatus(201)
            ->assertJsonPath('data.interaction.type', 'Call')
            ->assertJsonPath('data.interaction.summary', 'Intro call')
            ->assertJsonPath('data.interaction.contact.full_name', 'Adaeze Okafor');

        $firstId = $first->json('data.interaction.id');

        // Contact's last_contacted_at synced
        $this->assertSame('2026-12-01 09:30', $contact->fresh()->last_contacted_at?->format('Y-m-d H:i'));

        // Log newer interaction with follow-up
        $second = $this->withToken($token)->postJson('/api/v1/interactions', [
            'contact_id' => $contact->id,
            'type' => 'Meeting',
            'occurred_at' => '2026-12-05 14:15',
            'summary' => 'Coffee in Victoria Island',
            'notes' => 'Agreed to review Q1 product deck.',
            'schedule_followup' => true,
            'followup_date' => '2026-12-12',
            'followup_note' => 'Send Q1 deck link',
        ]);

        $second->assertStatus(201)
            ->assertJsonPath('data.interaction.followup_date', '2026-12-12')
            ->assertJsonPath('data.interaction.followup_note', 'Send Q1 deck link');

        $secondId = $second->json('data.interaction.id');

        $this->assertSame('2026-12-05 14:15', $contact->fresh()->last_contacted_at?->format('Y-m-d H:i'));

        // List returns newest first
        $this->withToken($token)->getJson('/api/v1/interactions')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.interactions.0.id', $secondId)
            ->assertJsonPath('data.interactions.1.id', $firstId);

        // Show single interaction
        $this->withToken($token)->getJson('/api/v1/interactions/'.$secondId)
            ->assertOk()
            ->assertJsonPath('data.interaction.summary', 'Coffee in Victoria Island');

        // PATCH clears follow-up when schedule_followup=false
        $this->withToken($token)->patchJson('/api/v1/interactions/'.$secondId, [
            'summary' => 'Lunch in Victoria Island',
            'schedule_followup' => false,
        ])->assertOk()
            ->assertJsonPath('data.interaction.summary', 'Lunch in Victoria Island')
            ->assertJsonPath('data.interaction.followup_date', null)
            ->assertJsonPath('data.interaction.followup_note', null);

        // Deleting newest interaction reverts contact.last_contacted_at to earlier one
        $this->withToken($token)->deleteJson('/api/v1/interactions/'.$secondId)
            ->assertOk();

        $this->assertSame('2026-12-01 09:30', $contact->fresh()->last_contacted_at?->format('Y-m-d H:i'));

        // Deleting remaining interaction clears last_contacted_at
        $this->withToken($token)->deleteJson('/api/v1/interactions/'.$firstId)
            ->assertOk();

        $this->assertNull($contact->fresh()->last_contacted_at);
    }

    public function test_interactions_filtering_search_and_validation_work(): void
    {
        $token = $this->signInOwner();

        $ada = Contact::query()->create(['full_name' => 'Adaeze Okafor', 'company' => 'Paystack']);
        $sarah = Contact::query()->create(['full_name' => 'Sarah Jenkins', 'company' => 'Monzo']);

        Interaction::query()->create([
            'contact_id' => $ada->id,
            'type' => 'Gift Idea',
            'occurred_at' => '2026-11-20 12:00:00',
            'summary' => 'Espresso blend',
            'notes' => 'Mentioned she loves Ethiopian single-origin beans.',
        ]);

        Interaction::query()->create([
            'contact_id' => $sarah->id,
            'type' => 'Call',
            'occurred_at' => '2026-12-04 16:00:00',
            'summary' => 'London launch debrief',
            'notes' => 'Asked us to follow up next Tuesday.',
            'followup_date' => '2026-12-09',
            'followup_note' => 'Share launch metrics',
        ]);

        // Search across notes/summary/contact name
        $this->withToken($token)->getJson('/api/v1/interactions?q=Ethiopian')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.interactions.0.type', 'Gift Idea');

        // Filter by contact + type
        $this->withToken($token)->getJson('/api/v1/interactions?contact_id='.$sarah->id.'&type=Call')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.interactions.0.summary', 'London launch debrief');

        // Filter by has_followup & date range
        $this->withToken($token)->getJson('/api/v1/interactions?has_followup=true&date_from=2026-12-01&date_to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.interactions.0.contact.full_name', 'Sarah Jenkins');

        // Pagination slices & metadata
        Interaction::query()->create([
            'contact_id' => $ada->id,
            'type' => 'Email',
            'occurred_at' => '2026-12-06 09:00:00',
            'summary' => 'Q1 roadmap',
            'notes' => 'Shared deck notes.',
        ]);

        $this->withToken($token)->getJson('/api/v1/interactions?per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.pagination.per_page', 2)
            ->assertJsonPath('data.pagination.current_page', 1)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonPath('data.pagination.from', 1)
            ->assertJsonPath('data.pagination.to', 2)
            ->assertJsonCount(2, 'data.interactions');

        $this->withToken($token)->getJson('/api/v1/interactions?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.from', 3)
            ->assertJsonPath('data.pagination.to', 3)
            ->assertJsonCount(1, 'data.interactions');

        // Validation errors
        $this->withToken($token)->postJson('/api/v1/interactions', [
            'contact_id' => 999999,
            'type' => 'InvalidType',
            'occurred_at' => 'not-a-date',
            'notes' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['contact_id', 'type', 'occurred_at', 'notes']);
    }

    public function test_interactions_web_page_requires_auth_and_renders_live_feed(): void
    {
        $this->get('/interactions')->assertRedirect('/login');

        $token = $this->signInOwner();

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/interactions')
            ->assertOk()
            ->assertSee('Interaction Log')
            ->assertSee('id="interactions-page"', false)
            ->assertSee('data-default-per-page="8"', false)
            ->assertSee('id="interactions-pagination"', false)
            ->assertSee('id="interactions-contact-filter" class="form-select-custom" data-searchable-select', false)
            ->assertSee('id="interaction-contact" name="contact_id" class="form-select-custom" data-searchable-select', false)
            ->assertSee('id="interactionModalForm"', false)
            ->assertSee('id="interaction-modal-submit"', false)
            ->assertSee('ppn-searchable-select.js')
            ->assertSee('ppn-interactions.js');
    }
}
