<?php

namespace Tests\Feature\Api\V1;

use App\Models\ApiToken;
use App\Models\Circle;
use App\Models\Contact;
use App\Models\Relationship;
use App\Models\RelationshipType;
use App\Services\OwnerProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelationshipsAndNetworkApiTest extends TestCase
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

    public function test_relationships_and_network_endpoints_require_unlocked_authentication(): void
    {
        $this->getJson('/api/v1/relationships')->assertStatus(401);
        $this->postJson('/api/v1/relationships', [])->assertStatus(401);
        $this->getJson('/api/v1/relationship-types')->assertStatus(401);
        $this->getJson('/api/v1/network/map')->assertStatus(401);
        $this->getJson('/api/v1/network/path?from=owner&to=1')->assertStatus(401);

        $token = $this->signInOwner();
        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        $this->withToken($token)->getJson('/api/v1/relationships')->assertStatus(423);
        $this->withToken($token)->getJson('/api/v1/relationship-types')->assertStatus(423);
        $this->withToken($token)->getJson('/api/v1/network/map')->assertStatus(423);
        $this->withToken($token)->getJson('/api/v1/network/path?from=owner&to=1')->assertStatus(423);
    }

    public function test_system_relationship_types_are_seeded_and_custom_types_support_crud_while_protecting_system_types(): void
    {
        $token = $this->signInOwner();

        $listResponse = $this->withToken($token)->getJson('/api/v1/relationship-types')
            ->assertOk()
            ->assertJsonPath('data.total', count(RelationshipType::DEFAULT_TYPES));

        $systemId = $listResponse->json('data.relationship_types.0.id');

        // System types cannot be updated or deleted
        $this->withToken($token)->putJson('/api/v1/relationship-types/'.$systemId, [
            'category' => 'Family',
            'forward_label' => 'Hacked',
            'reciprocal_label' => 'Hacked',
        ])->assertStatus(403)
            ->assertJsonPath('error_code', 'SYSTEM_TYPE_PROTECTED');

        $this->withToken($token)->deleteJson('/api/v1/relationship-types/'.$systemId)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'SYSTEM_TYPE_PROTECTED');

        // Create a custom type
        $created = $this->withToken($token)->postJson('/api/v1/relationship-types', [
            'category' => 'Custom',
            'forward_label' => 'Godparent',
            'reciprocal_label' => 'Godchild',
        ])->assertStatus(201)
            ->assertJsonPath('data.relationship_type.is_system', false)
            ->assertJsonPath('data.relationship_type.forward_label', 'Godparent')
            ->assertJsonPath('data.relationship_type.reciprocal_label', 'Godchild');

        $customTypeId = $created->json('data.relationship_type.id');

        // Duplicate forward_label (case-insensitive) rejected
        $this->withToken($token)->postJson('/api/v1/relationship-types', [
            'category' => 'Custom',
            'forward_label' => 'godparent',
            'reciprocal_label' => 'Godchild',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['forward_label']);

        // Link two contacts using the custom type
        $ada = Contact::query()->create(['full_name' => 'Adaeze Okafor']);
        $chidi = Contact::query()->create(['full_name' => 'Chidi Nwosu']);

        $rel = $this->withToken($token)->postJson('/api/v1/relationships', [
            'from' => $ada->id,
            'to' => $chidi->id,
            'relationship_type_id' => $customTypeId,
            'note' => 'Family christening in Enugu.',
        ])->assertStatus(201)
            ->assertJsonPath('data.relationship.label', 'Godparent')
            ->assertJsonPath('data.relationship.reciprocal', 'Godchild');

        $relId = $rel->json('data.relationship.id');

        // Update custom type
        $this->withToken($token)->putJson('/api/v1/relationship-types/'.$customTypeId, [
            'category' => 'Family',
            'forward_label' => 'Godmother',
            'reciprocal_label' => 'Goddaughter',
        ])->assertOk()
            ->assertJsonPath('data.relationship_type.category', 'Family')
            ->assertJsonPath('data.relationship_type.forward_label', 'Godmother');

        // Delete custom type; existing relationship preserves its stored labels
        $this->withToken($token)->deleteJson('/api/v1/relationship-types/'.$customTypeId)
            ->assertOk();

        $preserved = Relationship::query()->findOrFail($relId);
        $this->assertNull($preserved->relationship_type_id);
        $this->assertSame('Godparent', $preserved->label);
        $this->assertSame('Godchild', $preserved->reciprocal);
    }

    public function test_contact_to_contact_and_owner_relationships_crud_normalization_and_validation(): void
    {
        $token = $this->signInOwner();

        $ada = Contact::query()->create(['full_name' => 'Adaeze Okafor']);
        $tunde = Contact::query()->create(['full_name' => 'Tunde Bakare']);
        $chidi = Contact::query()->create(['full_name' => 'Chidi Nwosu']);

        // Create via catalog type
        $r1 = $this->withToken($token)->postJson('/api/v1/relationships', [
            'from' => $ada->id,
            'to' => $tunde->id,
            'relationship_type' => 'Mentor',
            'note' => 'Met at Lagos Founders Dinner.',
        ])->assertStatus(201)
            ->assertJsonPath('data.graph_edge.from', $ada->id)
            ->assertJsonPath('data.graph_edge.to', $tunde->id)
            ->assertJsonPath('data.graph_edge.category', 'Professional')
            ->assertJsonPath('data.graph_edge.label', 'Mentor')
            ->assertJsonPath('data.graph_edge.reciprocal', 'Mentee')
            ->assertJsonPath('data.graph_edge.note', 'Met at Lagos Founders Dinner.');

        $r1Id = $r1->json('data.relationship.id');

        // Duplicate (same direction and reverse reciprocal direction) rejected
        $this->withToken($token)->postJson('/api/v1/relationships', [
            'from' => $ada->id,
            'to' => $tunde->id,
            'relationship_type' => 'Mentor',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['relationship_type']);

        $this->withToken($token)->postJson('/api/v1/relationships', [
            'from' => $tunde->id,
            'to' => $ada->id,
            'relationship_type' => 'Mentee',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['relationship_type']);

        // Create inline __custom__ using modal field aliases
        $r2 = $this->withToken($token)->postJson('/api/v1/relationships', [
            'contact_a_id' => $chidi->id,
            'contact_b_id' => $ada->id,
            'relationship_type' => '__custom__',
            'custom_forward_label' => 'Alumni Chapter Lead',
            'custom_reciprocal_label' => 'Alumni Member',
            'notes' => 'London chapter meetup.',
        ])->assertStatus(201)
            ->assertJsonPath('data.relationship.category', 'Custom')
            ->assertJsonPath('data.relationship.label', 'Alumni Chapter Lead')
            ->assertJsonPath('data.relationship.reciprocal', 'Alumni Member');

        $r2Id = $r2->json('data.relationship.id');

        // Owner link submitted with to='owner' normalizes to from='owner' and swaps label <-> reciprocal
        $r3 = $this->withToken($token)->postJson('/api/v1/relationships', [
            'from' => $chidi->id,
            'to' => 'owner',
            'relationship_type' => 'Parent',
            'note' => 'Direct family link.',
        ])->assertStatus(201)
            ->assertJsonPath('data.relationship.is_owner_link', true)
            ->assertJsonPath('data.relationship.from', 'owner')
            ->assertJsonPath('data.relationship.to', $chidi->id)
            ->assertJsonPath('data.relationship.label', 'Child')
            ->assertJsonPath('data.relationship.reciprocal', 'Parent')
            ->assertJsonPath('data.graph_edge.id', 'owner-'.$this->getLastRelationshipId())
            ->assertJsonPath('data.graph_edge.contact_id', $chidi->id);

        $r3Id = $r3->json('data.relationship.id');

        // Self-link & nonexistent contact rejected
        $this->withToken($token)->postJson('/api/v1/relationships', [
            'from' => $ada->id,
            'to' => $ada->id,
            'relationship_type' => 'Friend',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['to']);

        $this->withToken($token)->postJson('/api/v1/relationships', [
            'from' => 'owner',
            'to' => 999999,
            'relationship_type' => 'Friend',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['to']);

        // List + filters
        $this->withToken($token)->getJson('/api/v1/relationships?category=Professional')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.relationships.0.id', $r1Id);

        $this->withToken($token)->getJson('/api/v1/relationships?include_owner=false')
            ->assertOk()
            ->assertJsonPath('data.total', 2);

        $this->withToken($token)->getJson('/api/v1/relationships?q=London')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.relationships.0.id', $r2Id);

        // PATCH update preserves endpoints & type while updating note
        $this->withToken($token)->patchJson('/api/v1/relationships/'.$r1Id, [
            'note' => 'Updated mentoring note.',
        ])->assertOk()
            ->assertJsonPath('data.relationship.label', 'Mentor')
            ->assertJsonPath('data.relationship.note', 'Updated mentoring note.');

        // Show & Delete
        $this->withToken($token)->getJson('/api/v1/relationships/'.$r3Id)
            ->assertOk()
            ->assertJsonPath('data.relationship.is_owner_link', true);

        $this->withToken($token)->deleteJson('/api/v1/relationships/'.$r2Id)->assertOk();
        $this->assertDatabaseMissing('relationships', ['id' => $r2Id]);
    }

    public function test_network_map_payload_pathfinder_and_cascade_delete_match_graph_contract(): void
    {
        $token = $this->signInOwner();

        $family = Circle::query()->create(['name' => 'Family', 'slug' => 'family', 'color' => '#072F1F']);
        $work = Circle::query()->create(['name' => 'Work', 'slug' => 'work', 'color' => '#22C55E']);

        $ada = Contact::query()->create(['full_name' => 'Adaeze Okafor', 'company' => 'Paystack', 'job_title' => 'Product Lead']);
        $ada->circles()->sync([$work->id]);
        $ada->phones()->create(['type' => 'WhatsApp', 'number' => '+234 803 412 8890', 'is_primary' => true]);
        $ada->emails()->create(['type' => 'Work', 'address' => 'ada@example.com', 'is_primary' => true]);
        $ada->addresses()->create(['label' => 'Home', 'city' => 'Lagos', 'country' => 'Nigeria']);

        $chidi = Contact::query()->create(['full_name' => 'Chidi Nwosu']);
        $chidi->circles()->sync([$family->id]);

        $sarah = Contact::query()->create(['full_name' => 'Sarah Jenkins']);
        $isolated = Contact::query()->create(['full_name' => 'Emeka Obi']);

        // owner -> Ada -> Chidi -> Sarah
        $this->withToken($token)->postJson('/api/v1/relationships', [
            'from' => 'owner',
            'to' => $ada->id,
            'relationship_type' => 'Close Friend',
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/relationships', [
            'from' => $ada->id,
            'to' => $chidi->id,
            'relationship_type' => 'Colleague',
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/relationships', [
            'from' => $sarah->id,
            'to' => $chidi->id,
            'relationship_type' => 'Mentor',
        ])->assertStatus(201);

        // Verify /api/v1/network/map structure
        $mapResp = $this->withToken($token)->getJson('/api/v1/network/map')
            ->assertOk()
            ->assertJsonPath('data.owner.id', 'owner')
            ->assertJsonPath('data.owner.name', 'Sylvester Eredire')
            ->assertJsonPath('data.contacts.0.id', $ada->id)
            ->assertJsonPath('data.contacts.0.circle', 'Work')
            ->assertJsonPath('data.contacts.0.whatsapp', '2348034128890')
            ->assertJsonPath('data.contacts.0.location', 'Lagos, Nigeria')
            ->assertJsonCount(2, 'data.relationships')
            ->assertJsonCount(1, 'data.owner_links');

        $ownerLink = $mapResp->json('data.owner_links.0');
        $this->assertSame('owner-'.$ownerLink['relationship_id'], $ownerLink['id']);
        $this->assertSame($ada->id, $ownerLink['contact_id']);

        // Multi-hop pathfinder: owner -> Ada -> Chidi -> Sarah (3 hops, reciprocal Mentee on last hop)
        $this->withToken($token)->getJson('/api/v1/network/path?from=owner&to='.$sarah->id)
            ->assertOk()
            ->assertJsonPath('data.found', true)
            ->assertJsonPath('data.hops', 3)
            ->assertJsonPath('data.edges.0.label', 'Close Friend')
            ->assertJsonPath('data.edges.1.label', 'Colleague')
            ->assertJsonPath('data.edges.2.label', 'Mentee');

        // Disconnected node returns found=false
        $this->withToken($token)->getJson('/api/v1/network/path?from=owner&to='.$isolated->id)
            ->assertOk()
            ->assertJsonPath('data.found', false);

        // Cascade delete: deleting Chidi removes both edges attached to Chidi cleanly
        $this->withToken($token)->deleteJson('/api/v1/contacts/'.$chidi->id)->assertOk();

        $this->withToken($token)->getJson('/api/v1/network/map')
            ->assertOk()
            ->assertJsonCount(0, 'data.relationships')
            ->assertJsonCount(1, 'data.owner_links');
    }

    public function test_network_web_page_requires_auth_and_renders_live_database_payload(): void
    {
        $this->get('/network')->assertRedirect('/login');

        $token = $this->signInOwner();

        $ada = Contact::query()->create(['full_name' => 'Live Graph Person A']);
        $tunde = Contact::query()->create(['full_name' => 'Live Graph Person B']);

        Relationship::query()->create([
            'is_owner_link' => false,
            'from_contact_id' => $ada->id,
            'to_contact_id' => $tunde->id,
            'category' => 'Professional',
            'label' => 'Co-Founder',
            'reciprocal' => 'Co-Founder',
            'note' => 'Real DB edge',
        ]);

        $response = $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/network')
            ->assertOk()
            ->assertSee('Network Map')
            ->assertSee('Live Graph Person A')
            ->assertSee('Live Graph Person B')
            ->assertSee('Real DB edge')
            ->assertDontSee('Brother and sister; grew up in Enugu.')
            ->assertSee('id="network-node-search" class="form-select-custom" data-searchable-select', false)
            ->assertDontSee('id="network-node-datalist"', false)
            ->assertSee('id="pathfinder-from" class="form-select-custom" data-searchable-select', false)
            ->assertSee('id="pathfinder-to" class="form-select-custom" data-searchable-select', false)
            ->assertSee('id="rel-contact-a" name="contact_a_id" class="form-select-custom" data-searchable-select', false)
            ->assertSee('id="rel-contact-b" name="contact_b_id" class="form-select-custom" data-searchable-select', false)
            ->assertSee('ppn-searchable-select.js')
            ->assertSee('ppn-network.js')
            ->assertSee('ppn-relationships.js');

        preg_match('/<script id="ppn-network-data" type="application\/json">(.*?)<\/script>/s', $response->getContent(), $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        $embedded = json_decode((string) $matches[1], true);

        $this->assertCount(2, $embedded['contacts']);
        $this->assertCount(1, $embedded['relationships']);
        $this->assertSame($ada->id, $embedded['relationships'][0]['from']);
        $this->assertSame($tunde->id, $embedded['relationships'][0]['to']);
        $this->assertSame('Co-Founder', $embedded['relationships'][0]['label']);
        $this->assertSame('Real DB edge', $embedded['relationships'][0]['note']);
    }

    private function getLastRelationshipId(): int
    {
        return (int) Relationship::query()->max('id');
    }
}
