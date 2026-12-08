<?php

namespace Tests\Feature\Api\V1;

use App\Models\ApiToken;
use App\Models\Circle;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Reminder;
use App\Services\OwnerProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class NotificationsApiTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'MyPrivate!Network#2026';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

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

    public function test_notifications_endpoint_requires_unlocked_authentication(): void
    {
        $this->getJson('/api/v1/notifications')->assertStatus(401);

        $token = $this->signInOwner();
        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        $this->withToken($token)->getJson('/api/v1/notifications')->assertStatus(423);
    }

    public function test_notifications_endpoint_handles_empty_database(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $this->withToken($token)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.summary.total', 0)
            ->assertJsonPath('data.summary.overdue', 0)
            ->assertJsonPath('data.summary.upcoming', 0)
            ->assertJsonPath('data.summary.badge_count', 0)
            ->assertJsonPath('data.summary.badge_variant', 'none');
    }

    public function test_notifications_endpoint_combines_reminders_and_checkins_sorted_by_urgency(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $weeklyCircle = Circle::query()->create([
            'name' => 'Test Circle',
            'slug' => 'test-circle',
            'cadence_days' => 7,
            'sort_order' => 1,
        ]);

        // Overdue check-in (5d overdue: 2026-12-03), Birthday today (2026-12-08), Far-out birthday excluded
        $chidi = Contact::query()->create([
            'full_name' => 'Chidi Nwosu',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-03',
        ]);
        $chidi->circles()->sync([$weeklyCircle->id]);

        // Upcoming 7d check-in even on 7d cadence (6d away: 2026-12-14) + Birthday today
        $dayeyi = Contact::query()->create([
            'full_name' => 'DAyeyi Djan',
            'birthday' => '1992-12-08',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-14',
        ]);
        $dayeyi->circles()->sync([$weeklyCircle->id]);

        // Anniversary in 5d (2026-12-13) + Far-out check-in (20d out -> excluded)
        $ngozi = Contact::query()->create([
            'full_name' => 'Ngozi Eze',
            'anniversary' => '2016-12-13',
            'cadence_enabled' => true,
            'cadence_mode' => 'custom',
            'cadence_days' => 30,
            'next_checkin_date' => '2026-12-28',
        ]);

        // Far-out birthday (30d out -> excluded) + Paused check-in (excluded)
        $emeka = Contact::query()->create([
            'full_name' => 'Emeka Obi',
            'birthday' => '1990-01-07',
            'cadence_enabled' => false,
            'next_checkin_date' => '2026-12-01',
        ]);

        // Overdue custom reminder (-3d: 2026-12-05)
        Reminder::query()->create([
            'contact_id' => $ngozi->id,
            'type' => 'Custom Milestone',
            'title' => 'Send Abuja Gift',
            'remind_date' => '2026-12-05',
            'recurrence' => 'none',
            'status' => Reminder::STATUS_PENDING,
        ]);

        // Completed custom reminder (must be excluded)
        Reminder::query()->create([
            'contact_id' => $emeka->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Already Done Task',
            'remind_date' => '2026-12-02',
            'recurrence' => 'none',
            'status' => Reminder::STATUS_COMPLETED,
            'completed_at' => now()->subDay(),
        ]);

        // Interaction follow-up in 2d (2026-12-10)
        Interaction::query()->create([
            'contact_id' => $chidi->id,
            'type' => 'Call',
            'occurred_at' => Carbon::parse('2026-12-07 11:00:00'),
            'summary' => 'Year-end catchup',
            'notes' => 'Discussed year-end plans.',
            'followup_date' => '2026-12-10',
            'followup_note' => 'Share London studio intro',
        ]);

        $res = $this->withToken($token)->getJson('/api/v1/notifications');
        $res->assertOk()
            ->assertJsonPath('data.summary.total', 6)
            ->assertJsonPath('data.summary.overdue', 2)
            ->assertJsonPath('data.summary.upcoming', 4)
            ->assertJsonPath('data.summary.reminders_total', 4)
            ->assertJsonPath('data.summary.reminders_overdue', 1)
            ->assertJsonPath('data.summary.reminders_upcoming', 3)
            ->assertJsonPath('data.summary.checkins_total', 2)
            ->assertJsonPath('data.summary.checkins_overdue', 1)
            ->assertJsonPath('data.summary.checkins_upcoming', 1)
            ->assertJsonPath('data.summary.badge_count', 6)
            ->assertJsonPath('data.summary.badge_variant', 'overdue');

        $items = $res->json('data.items');
        $this->assertCount(6, $items);

        // Order by days_delta ASC (-5, -3, 0, +2, +5, +6)
        $this->assertSame('checkin', $items[0]['category']);
        $this->assertSame('Chidi Nwosu', $items[0]['subject']);
        $this->assertSame('/reconnect?status=overdue', $items[0]['url']);
        $this->assertTrue($items[0]['is_overdue']);

        $this->assertSame('reminder', $items[1]['category']);
        $this->assertSame('Send Abuja Gift', $items[1]['detail']);
        $this->assertSame('/reminders?view=overdue', $items[1]['url']);
        $this->assertTrue($items[1]['is_overdue']);

        $this->assertSame('reminder', $items[2]['category']);
        $this->assertSame('birthday', $items[2]['subtype']);
        $this->assertSame('DAyeyi Djan', $items[2]['subject']);
        $this->assertSame('/reminders?view=week', $items[2]['url']);
        $this->assertFalse($items[2]['is_overdue']);

        $this->assertSame('reminder', $items[3]['category']);
        $this->assertSame('followup', $items[3]['subtype']);
        $this->assertSame('Share London studio intro', $items[3]['detail']);
        $this->assertSame('/reminders?view=week', $items[3]['url']);

        $this->assertSame('reminder', $items[4]['category']);
        $this->assertSame('anniversary', $items[4]['subtype']);
        $this->assertSame('Ngozi Eze', $items[4]['subject']);

        $this->assertSame('checkin', $items[5]['category']);
        $this->assertSame('DAyeyi Djan', $items[5]['subject']);
        $this->assertSame('/reconnect?status=upcoming', $items[5]['url']);
    }

    public function test_notifications_endpoint_returns_upcoming_variant_when_nothing_is_overdue(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $circle = Circle::query()->create([
            'name' => 'Close Friends',
            'slug' => 'close-friends',
            'cadence_days' => 7,
            'sort_order' => 1,
        ]);

        $dayeyi = Contact::query()->create([
            'full_name' => 'DAyeyi Djan',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-14', // +6d
        ]);
        $dayeyi->circles()->sync([$circle->id]);

        Reminder::query()->create([
            'contact_id' => $dayeyi->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Send design deck',
            'remind_date' => '2026-12-10', // +2d
            'recurrence' => 'none',
            'status' => Reminder::STATUS_PENDING,
        ]);

        $this->withToken($token)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.summary.total', 2)
            ->assertJsonPath('data.summary.overdue', 0)
            ->assertJsonPath('data.summary.upcoming', 2)
            ->assertJsonPath('data.summary.badge_count', 2)
            ->assertJsonPath('data.summary.badge_variant', 'upcoming');

        $this->withToken($token)->getJson('/api/v1/reminders')
            ->assertOk()
            ->assertJsonPath('data.summary.badge_count', 1)
            ->assertJsonPath('data.summary.badge_variant', 'upcoming');
    }

    public function test_authenticated_navbar_renders_live_notification_bell_without_hardcoded_dummy_items(): void
    {
        $token = $this->signInOwner();

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/')
            ->assertOk()
            ->assertSee('id="btn-notifications"', false)
            ->assertSee('id="navbar-notifications-menu"', false)
            ->assertSee('data-notifications-endpoint="/api/v1/notifications"', false)
            ->assertSee('id="navbar-notification-list"', false)
            ->assertSee('id="navbar-notification-badge"', false)
            ->assertSee('id="sidebar-reminders-badge"', false)
            ->assertDontSee('Birthday today: <strong>Adaeze Okafor</strong>', false)
            ->assertDontSee('Overdue check-in: <strong>Chidi Nwosu</strong>', false)
            ->assertDontSee('Ask Tunde about the Lagos launch', false);
    }
}
