<?php

namespace Tests\Feature\Api\V1;

use App\Models\ApiToken;
use App\Models\Circle;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContactsApiTest extends TestCase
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

    private function fakePngUpload(string $filename = 'avatar.png'): UploadedFile
    {
        // Valid 1x1 transparent PNG binary (works without GD extension)
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        );

        return UploadedFile::fake()->createWithContent($filename, $pngBytes);
    }

    public function test_contacts_endpoints_require_unlocked_authentication(): void
    {
        $this->getJson('/api/v1/contacts')->assertStatus(401)->assertJsonPath('error_code', 'UNAUTHENTICATED');
        $this->getJson('/api/v1/contacts/search?q=Ada')->assertStatus(401);
        $this->postJson('/api/v1/contacts', ['full_name' => 'Adaeze'])->assertStatus(401);

        $token = $this->signInOwner();
        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        $this->withToken($token)->getJson('/api/v1/contacts')->assertStatus(423)->assertJsonPath('error_code', 'SESSION_LOCKED');
        $this->withToken($token)->postJson('/api/v1/contacts', ['full_name' => 'Adaeze'])->assertStatus(423);
    }

    public function test_owner_can_create_full_contact_with_relations_and_quick_actions(): void
    {
        $token = $this->signInOwner();

        $circle = Circle::query()->create([
            'name' => 'Close Friends',
            'slug' => 'close-friends',
            'color' => '#B4F105',
            'cadence_days' => 30,
        ]);

        $investorTag = Tag::query()->create([
            'name' => 'Investor',
            'slug' => 'investor',
            'color' => '#22C55E',
        ]);

        $create = $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => 'Adaeze Okafor',
            'nickname' => 'Ada',
            'gender' => 'Female',
            'company' => 'Paystack Partners',
            'job_title' => 'Product Lead',
            'birthday' => '1992-12-05',
            'anniversary' => '2020-08-14',
            'bio' => 'Met at the Lagos Founders Dinner in 2019.',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'is_favorite' => true,
            'phones' => [
                ['type' => 'Mobile', 'number' => '+234 803 412 8890', 'is_primary' => true],
                ['type' => 'WhatsApp', 'number' => '+234 803 412 8890'],
            ],
            'emails' => [
                ['type' => 'Personal', 'address' => 'Adaeze.Okafor@Example.com', 'is_primary' => true],
            ],
            'addresses' => [
                [
                    'label' => 'Home',
                    'street' => '14 Adeola Odeku Street',
                    'city' => 'Lagos',
                    'state' => 'Lagos State',
                    'country' => 'Nigeria',
                    'postal_code' => '101241',
                ],
            ],
            'socials' => [
                'linkedin' => 'https://linkedin.com/in/adaeze-okafor',
                'x' => '@adaezeokafor',
            ],
            'extra_socials' => [
                ['platform' => 'GitHub', 'url' => 'https://github.com/adaeze'],
            ],
            'custom_attributes' => [
                ['name' => 'Favorite Coffee', 'value' => 'Iced oat flat white'],
            ],
            'circle_ids' => [$circle->id],
            'tag_ids' => [$investorTag->id],
            'tags' => ['Lagos'],
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.contact.full_name', 'Adaeze Okafor')
            ->assertJsonPath('data.contact.effective_cadence_days', 30)
            ->assertJsonPath('data.contact.is_favorite', true)
            ->assertJsonPath('data.contact.quick_actions.tel', 'tel:+2348034128890')
            ->assertJsonPath('data.contact.quick_actions.mailto', 'mailto:adaeze.okafor@example.com')
            ->assertJsonPath('data.contact.quick_actions.whatsapp', 'https://wa.me/2348034128890')
            ->assertJsonCount(2, 'data.contact.phones')
            ->assertJsonCount(1, 'data.contact.emails')
            ->assertJsonCount(1, 'data.contact.addresses')
            ->assertJsonCount(3, 'data.contact.socials')
            ->assertJsonCount(1, 'data.contact.custom_attributes')
            ->assertJsonCount(1, 'data.contact.circles')
            ->assertJsonCount(2, 'data.contact.tags');

        $this->assertNotNull($create->json('data.contact.next_checkin_date'));
        $this->assertDatabaseHas('tags', ['name' => 'Lagos']);
    }

    public function test_contact_creation_and_update_validate_inputs(): void
    {
        $token = $this->signInOwner();

        $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => '',
            'birthday' => '05-12-1992',
            'emails' => [['type' => 'Personal', 'address' => 'not-an-email']],
            'circle_ids' => [9999],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['full_name', 'birthday', 'emails.0.address', 'circle_ids.0']);
    }

    public function test_owner_can_edit_and_partially_patch_and_delete_contact(): void
    {
        $token = $this->signInOwner();

        $created = $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => 'Chidi Nwosu',
            'company' => 'Foster Studio',
            'phones' => [['type' => 'Mobile', 'number' => '+447700900412']],
            'emails' => [['type' => 'Work', 'address' => 'chidi@foster.example']],
        ])->assertStatus(201);

        $contactId = $created->json('data.contact.id');

        // Partial PATCH updates is_favorite without wiping phones or emails
        $this->withToken($token)->patchJson('/api/v1/contacts/'.$contactId, [
            'is_favorite' => true,
        ])->assertOk()
            ->assertJsonPath('data.contact.is_favorite', true)
            ->assertJsonCount(1, 'data.contact.phones')
            ->assertJsonCount(1, 'data.contact.emails');

        // Full PUT replaces nested phones/custom_attributes
        $this->withToken($token)->putJson('/api/v1/contacts/'.$contactId, [
            'full_name' => 'Chidi Nwosu Jr.',
            'company' => 'Foster London',
            'cadence_enabled' => false,
            'phones' => [['type' => 'Work', 'number' => '+447700900999']],
            'custom_attributes' => [['name' => 'Alma Mater', 'value' => 'UCL']],
        ])->assertOk()
            ->assertJsonPath('data.contact.full_name', 'Chidi Nwosu Jr.')
            ->assertJsonPath('data.contact.company', 'Foster London')
            ->assertJsonPath('data.contact.cadence_enabled', false)
            ->assertJsonPath('data.contact.next_checkin_date', null)
            ->assertJsonPath('data.contact.phones.0.number', '+447700900999')
            ->assertJsonPath('data.contact.custom_attributes.0.value', 'UCL');

        // Show single
        $this->withToken($token)->getJson('/api/v1/contacts/'.$contactId)
            ->assertOk()
            ->assertJsonPath('data.contact.full_name', 'Chidi Nwosu Jr.');

        // Delete contact
        $this->withToken($token)->deleteJson('/api/v1/contacts/'.$contactId)->assertOk();
        $this->withToken($token)->getJson('/api/v1/contacts/'.$contactId)
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'NOT_FOUND');
    }

    public function test_full_text_search_and_multi_criteria_filtering_work(): void
    {
        $token = $this->signInOwner();

        $work = Circle::query()->create(['name' => 'Work', 'slug' => 'work', 'color' => '#22C55E', 'cadence_days' => 60]);
        $family = Circle::query()->create(['name' => 'Family', 'slug' => 'family', 'color' => '#072F1F', 'cadence_days' => 14]);

        $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => 'Sarah Jenkins',
            'nickname' => 'Saz',
            'company' => 'TechHub London',
            'birthday' => '1990-05-12',
            'bio' => 'Organizes founders breakfast.',
            'is_favorite' => true,
            'phones' => [['type' => 'Mobile', 'number' => '+447700900891']],
            'emails' => [['type' => 'Work', 'address' => 'sarah@techhub.example']],
            'addresses' => [['label' => 'Work', 'city' => 'London', 'country' => 'UK']],
            'custom_attributes' => [['name' => 'Dietary Restrictions', 'value' => 'Vegan']],
            'circle_ids' => [$work->id],
            'tags' => ['Mentor'],
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => 'Tunde Bakare',
            'company' => 'VeloPay',
            'birthday' => '1988-11-20',
            'addresses' => [['label' => 'Home', 'city' => 'Lagos', 'country' => 'Nigeria']],
            'circle_ids' => [$work->id],
            'tags' => ['Investor'],
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => 'Ngozi Eze',
            'company' => 'Nisa Premier',
            'birthday' => '1994-05-03',
            'addresses' => [['label' => 'Home', 'city' => 'Abuja', 'country' => 'Nigeria']],
            'circle_ids' => [$family->id],
        ])->assertStatus(201);

        // Search by custom attribute value
        $this->withToken($token)->getJson('/api/v1/contacts?q=Vegan')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.contacts.0.full_name', 'Sarah Jenkins');

        // Search by phone fragment
        $this->withToken($token)->getJson('/api/v1/contacts?q=900891')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.contacts.0.full_name', 'Sarah Jenkins');

        // Multi-criteria: Work + London
        $this->withToken($token)->getJson('/api/v1/contacts?circle=Work&location=London')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.contacts.0.full_name', 'Sarah Jenkins');

        // Birthday month filter (May = 5)
        $this->withToken($token)->getJson('/api/v1/contacts?birthday_month=5&sort=name_desc')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.contacts.0.full_name', 'Sarah Jenkins')
            ->assertJsonPath('data.contacts.1.full_name', 'Ngozi Eze');

        // Quick search returns grouped contacts, circles, tags
        $this->withToken($token)->getJson('/api/v1/contacts/search?q=Ment')
            ->assertOk()
            ->assertJsonCount(1, 'data.contacts')
            ->assertJsonCount(1, 'data.tags')
            ->assertJsonPath('data.contacts.0.full_name', 'Sarah Jenkins')
            ->assertJsonPath('data.tags.0.name', 'Mentor');
    }

    public function test_contact_photo_is_stored_encrypted_and_served_decrypted(): void
    {
        Storage::fake('local');
        $token = $this->signInOwner();

        $created = $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => 'Kemi Adeyemi',
        ])->assertStatus(201);

        $contactId = $created->json('data.contact.id');
        $upload = $this->fakePngUpload('kemi.png');
        $rawBytes = $upload->get();

        // Upload photo
        $this->withToken($token)->post('/api/v1/contacts/'.$contactId.'/photo', [
            'photo' => $upload,
        ])->assertOk()
            ->assertJsonPath('data.contact.photo_url', '/api/v1/contacts/'.$contactId.'/photo');

        $contact = Contact::query()->findOrFail($contactId);
        $this->assertNotNull($contact->photo_path);
        Storage::disk('local')->assertExists($contact->photo_path);

        // Verify stored file is encrypted (not plaintext PNG bytes)
        $storedBytes = Storage::disk('local')->get($contact->photo_path);
        $this->assertNotSame($rawBytes, $storedBytes);

        // Serving decrypted photo returns original bytes
        $photoResp = $this->withToken($token)->get('/api/v1/contacts/'.$contactId.'/photo');
        $photoResp->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->assertSame($rawBytes, $photoResp->getContent());

        // Delete photo removes file and clears URL
        $storedPath = $contact->photo_path;
        $this->withToken($token)->deleteJson('/api/v1/contacts/'.$contactId.'/photo')
            ->assertOk()
            ->assertJsonPath('data.contact.photo_url', null);

        Storage::disk('local')->assertMissing($storedPath);
        $this->withToken($token)->get('/api/v1/contacts/'.$contactId.'/photo')->assertStatus(404);
    }

    public function test_multipart_wizard_create_and_edit_with_remove_photo_work(): void
    {
        Storage::fake('local');
        $token = $this->signInOwner();

        $circle = Circle::query()->create([
            'name' => 'Founders Circle',
            'slug' => 'founders-circle',
            'color' => '#B4F105',
            'cadence_days' => 21,
        ]);

        $photo = $this->fakePngUpload('wizard.png');

        $create = $this->withToken($token)->post('/api/v1/contacts', [
            'full_name' => 'Amara Obi',
            'nickname' => 'Amy',
            'company' => 'Lagos Labs',
            'cadence_enabled' => '1',
            'cadence_mode' => 'circle_default',
            'cadence_days' => '',
            'circle_ids' => [(string) $circle->id],
            'tags' => ['Tech', 'Founder'],
            'phones' => [['type' => 'Mobile', 'number' => '+2348011112222']],
            'emails' => [['type' => 'Personal', 'address' => 'amara@lagoslabs.example']],
            'socials' => ['linkedin' => 'https://linkedin.com/in/amara'],
            'custom_attributes' => [['name' => 'Hometown', 'value' => 'Enugu']],
            'photo' => $photo,
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('data.contact.full_name', 'Amara Obi')
            ->assertJsonPath('data.contact.effective_cadence_days', 21)
            ->assertJsonCount(1, 'data.contact.circles')
            ->assertJsonCount(2, 'data.contact.tags');

        $contactId = $create->json('data.contact.id');
        $contact = Contact::query()->findOrFail($contactId);
        $storedPath = $contact->photo_path;
        $this->assertNotNull($storedPath);
        Storage::disk('local')->assertExists($storedPath);

        // Multipart PUT via _method spoofing (how FormData submits edit form) + remove_photo=1 + clear circles/tags
        $update = $this->withToken($token)->post('/api/v1/contacts/'.$contactId, [
            '_method' => 'PUT',
            'full_name' => 'Amara Obi-Kalu',
            'cadence_enabled' => '1',
            'cadence_mode' => 'custom',
            'cadence_days' => '45',
            'remove_photo' => '1',
            'circle_ids' => '',
            'tags' => '',
        ]);

        $update->assertOk()
            ->assertJsonPath('data.contact.full_name', 'Amara Obi-Kalu')
            ->assertJsonPath('data.contact.effective_cadence_days', 45)
            ->assertJsonPath('data.contact.photo_url', null)
            ->assertJsonCount(0, 'data.contact.circles')
            ->assertJsonCount(0, 'data.contact.tags');

        Storage::disk('local')->assertMissing($storedPath);
    }

    public function test_contacts_index_and_edit_web_pages_use_database_circles_and_tags(): void
    {
        $this->get('/contacts')->assertRedirect('/login');

        $token = $this->signInOwner();

        $dbCircle = Circle::query()->create([
            'name' => 'Advisory Board',
            'slug' => 'advisory-board',
            'color' => '#3B82F6',
            'cadence_days' => 60,
        ]);

        $dbTag = Tag::query()->create([
            'name' => 'Angel Backer',
            'slug' => 'angel-backer',
            'color' => '#22C55E',
        ]);

        $contact = Contact::query()->create([
            'full_name' => 'Tobi Daniels',
            'company' => 'PayCo',
        ]);
        $contact->circles()->sync([$dbCircle->id]);
        $contact->tags()->sync([$dbTag->id]);

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/contacts')
            ->assertOk()
            ->assertSee('id="contacts-page"', false)
            ->assertSee('data-default-per-page="9"', false)
            ->assertSee('id="contacts-pagination"', false)
            ->assertSee('id="wiz-circles-grid"', false)
            ->assertSee('id="wiz-tag-suggestions"', false)
            ->assertSee('id="wiz-contact-id"', false)
            ->assertSee('id="wiz-remove-photo-flag"', false)
            ->assertSee('id="wiz-photo-url"', false)
            ->assertSee('data-wiz-submit="save-now"', false)
            ->assertSee('data-wiz-submit="submit"', false)
            ->assertSee('assets/images/default-avatar.svg', false)
            ->assertDontSee('id="wiz-photo-input"', false)
            ->assertSee('Loading circles from your database...')
            ->assertDontSee('id="wiz-circle-', false);

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/contacts/'.$contact->id.'/edit')
            ->assertRedirect('/contacts')
            ->assertSessionHas('edit_contact_id', $contact->id);

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->followingRedirects()
            ->get('/contacts/'.$contact->id.'/edit')
            ->assertOk()
            ->assertSee('data-edit-contact-id="'.$contact->id.'"', false);

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/contacts/999999/edit')
            ->assertStatus(404);
    }

    public function test_contact_can_store_update_and_clear_external_photo_url(): void
    {
        $token = $this->signInOwner();

        // Reject unsafe or invalid URLs
        $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => 'Bad URL Contact',
            'photo_url' => 'javascript:alert(1)',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['photo_url']);

        $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => 'Not A URL',
            'photo_url' => 'not-a-valid-url',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['photo_url']);

        // Create with valid https photo_url
        $create = $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => 'Adaeze Okafor',
            'photo_url' => 'https://images.example.com/ada.jpg',
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('data.contact.photo_url', 'https://images.example.com/ada.jpg');

        $contactId = $create->json('data.contact.id');

        $this->withToken($token)->getJson('/api/v1/contacts/'.$contactId)
            ->assertOk()
            ->assertJsonPath('data.contact.photo_url', 'https://images.example.com/ada.jpg');

        // Update photo_url via PUT
        $this->withToken($token)->putJson('/api/v1/contacts/'.$contactId, [
            'full_name' => 'Adaeze Okafor',
            'photo_url' => 'https://images.example.com/ada-new.png',
        ])->assertOk()
            ->assertJsonPath('data.contact.photo_url', 'https://images.example.com/ada-new.png');

        // Clear via remove_photo=1
        $this->withToken($token)->putJson('/api/v1/contacts/'.$contactId, [
            'full_name' => 'Adaeze Okafor',
            'remove_photo' => true,
        ])->assertOk()
            ->assertJsonPath('data.contact.photo_url', null);
    }

    public function test_wizard_json_edit_payload_updates_contact_and_supports_long_photo_url(): void
    {
        $token = $this->signInOwner();

        $circle = Circle::query()->create([
            'name' => 'Family',
            'slug' => 'family',
            'color' => '#339B2C',
            'cadence_days' => 14,
        ]);

        $contact = Contact::query()->create([
            'full_name' => 'Nana Banyin Ayeyi Djan',
            'nickname' => 'AD',
            'company' => '200 OK Studios',
        ]);

        // Long >1000 char signed CDN URL (up to 2048 chars)
        $longPhotoUrl = 'https://cdn.example.com/avatars/user.jpg?sig='.str_repeat('a', 1150);

        $response = $this->withToken($token)->putJson('/api/v1/contacts/'.$contact->id, [
            'full_name' => 'Nana Banyin Ayeyi Djan Updated',
            'nickname' => 'AD',
            'photo_url' => $longPhotoUrl,
            'gender' => 'Male',
            'company' => '200 OK Studios',
            'job_title' => 'Founder & CTO',
            'birthday' => '1995-02-03',
            'anniversary' => '2026-12-08',
            'bio' => 'Updated bio from Step 1 Save Changes',
            'next_checkin_date' => '2026-12-19',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'cadence_days' => null,
            'phones' => [
                ['type' => 'Mobile', 'number' => '+233546311192'],
            ],
            'emails' => [
                ['type' => 'Personal', 'address' => 'ayeyidjan@gmail.com'],
            ],
            'addresses' => [
                [
                    'label' => 'Home',
                    'street' => '1 Mount Nebo Street',
                    'city' => 'Kwabenya',
                    'state' => '',
                    'country' => 'Ghana',
                    'postal_code' => '',
                ],
            ],
            'socials' => [],
            'extra_socials' => [],
            'custom_attributes' => [],
            'circle_ids' => [$circle->id],
            'tags' => ['Investor', 'Founder'],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.contact.full_name', 'Nana Banyin Ayeyi Djan Updated')
            ->assertJsonPath('data.contact.job_title', 'Founder & CTO')
            ->assertJsonPath('data.contact.photo_url', $longPhotoUrl)
            ->assertJsonPath('data.contact.birthday', '1995-02-03')
            ->assertJsonCount(1, 'data.contact.phones')
            ->assertJsonCount(1, 'data.contact.emails')
            ->assertJsonCount(1, 'data.contact.addresses')
            ->assertJsonCount(0, 'data.contact.socials')
            ->assertJsonCount(1, 'data.contact.circles')
            ->assertJsonCount(2, 'data.contact.tags');

        // Reject data: base64 URIs with helpful validation message
        $this->withToken($token)->putJson('/api/v1/contacts/'.$contact->id, [
            'full_name' => 'Nana Banyin Ayeyi Djan Updated',
            'photo_url' => 'data:image/jpeg;base64,/9j/4AAQSkZJRg==',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['photo_url'])
            ->assertJsonPath(
                'errors.photo_url.0',
                'Please enter a valid direct image URL starting with http:// or https:// (base64 data: links are not supported).'
            );
    }

    public function test_contacts_list_pagination_returns_accurate_slices_and_metadata(): void
    {
        $token = $this->signInOwner();

        $circle = Circle::query()->create([
            'name' => 'Inner Circle',
            'slug' => 'inner-circle',
            'color' => '#072F1F',
            'cadence_days' => 14,
        ]);

        for ($i = 1; $i <= 12; $i++) {
            $contact = Contact::query()->create([
                'full_name' => sprintf('Contact %02d', $i),
            ]);

            if ($i <= 3) {
                $contact->circles()->sync([$circle->id]);
            }
        }

        // Page 1 of 12 with per_page=9
        $this->withToken($token)->getJson('/api/v1/contacts?per_page=9&page=1')
            ->assertOk()
            ->assertJsonCount(9, 'data.contacts')
            ->assertJsonPath('data.pagination.current_page', 1)
            ->assertJsonPath('data.pagination.per_page', 9)
            ->assertJsonPath('data.pagination.total', 12)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonPath('data.pagination.from', 1)
            ->assertJsonPath('data.pagination.to', 9)
            ->assertJsonPath('data.contacts.0.full_name', 'Contact 01')
            ->assertJsonPath('data.contacts.8.full_name', 'Contact 09');

        // Page 2 of 12 with per_page=9
        $this->withToken($token)->getJson('/api/v1/contacts?per_page=9&page=2')
            ->assertOk()
            ->assertJsonCount(3, 'data.contacts')
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.per_page', 9)
            ->assertJsonPath('data.pagination.total', 12)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonPath('data.pagination.from', 10)
            ->assertJsonPath('data.pagination.to', 12)
            ->assertJsonPath('data.contacts.0.full_name', 'Contact 10')
            ->assertJsonPath('data.contacts.2.full_name', 'Contact 12');

        // Filtered pagination by circle_id with per_page=2&page=2
        $this->withToken($token)->getJson('/api/v1/contacts?circle_id='.$circle->id.'&per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data.contacts')
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.per_page', 2)
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonPath('data.pagination.from', 3)
            ->assertJsonPath('data.pagination.to', 3)
            ->assertJsonPath('data.contacts.0.full_name', 'Contact 03');
    }

    public function test_contacts_options_endpoint_returns_all_contacts_without_100_item_cap(): void
    {
        $token = $this->signInOwner();

        $circle = Circle::query()->create([
            'name' => 'Work',
            'slug' => 'work',
            'color' => '#22C55E',
        ]);

        for ($i = 1; $i <= 110; $i++) {
            $contact = Contact::query()->create([
                'full_name' => sprintf('Directory Contact %03d', $i),
                'company' => $i === 110 ? 'SpecialSearchCo' : 'Acme',
            ]);

            if ($i === 1) {
                $contact->circles()->sync([$circle->id]);
            }
        }

        $this->withToken($token)->getJson('/api/v1/contacts/options')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.total', 110)
            ->assertJsonCount(110, 'data.contacts')
            ->assertJsonPath('data.contacts.0.full_name', 'Directory Contact 001')
            ->assertJsonPath('data.contacts.0.circles.0.name', 'Work')
            ->assertJsonPath('data.contacts.109.full_name', 'Directory Contact 110');

        $this->withToken($token)->getJson('/api/v1/contacts/options?q=SpecialSearchCo')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonCount(1, 'data.contacts')
            ->assertJsonPath('data.contacts.0.full_name', 'Directory Contact 110');
    }
}
