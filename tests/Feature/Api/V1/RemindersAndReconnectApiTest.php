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

class RemindersAndReconnectApiTest extends TestCase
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

    public function test_reminders_and_reconnect_endpoints_require_unlocked_authentication(): void
    {
        $this->getJson('/api/v1/reminders')->assertStatus(401);
        $this->getJson('/api/v1/reminders/calendar.ics')->assertStatus(401);
        $this->postJson('/api/v1/reminders', [])->assertStatus(401);
        $this->getJson('/api/v1/reconnect')->assertStatus(401);
        $this->postJson('/api/v1/reconnect/checkins', [])->assertStatus(401);

        $token = $this->signInOwner();
        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        $this->withToken($token)->getJson('/api/v1/reminders')->assertStatus(423);
        $this->withToken($token)->getJson('/api/v1/reminders/calendar.ics')->assertStatus(423);
        $this->withToken($token)->postJson('/api/v1/reminders', [])->assertStatus(423);
        $this->withToken($token)->getJson('/api/v1/reconnect')->assertStatus(423);
        $this->withToken($token)->postJson('/api/v1/reconnect/checkins', [])->assertStatus(423);
    }

    public function test_owner_can_create_view_update_complete_reopen_dismiss_and_delete_reminders(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $contact = Contact::query()->create([
            'full_name' => 'Sarah Jenkins',
            'company' => 'TechHub London',
        ]);

        // Validation failure
        $this->withToken($token)->postJson('/api/v1/reminders', [
            'contact_id' => $contact->id,
            'type' => 'InvalidType',
            'title' => '',
            'remind_date' => 'bad-date',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['type', 'title', 'remind_date']);

        // Create
        $created = $this->withToken($token)->postJson('/api/v1/reminders', [
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Ask Sarah how her product launch went',
            'remind_date' => '2026-12-10',
            'remind_time' => '09:30',
            'recurrence' => 'none',
            'lead_times' => ['1_day', 'day_of'],
            'channels' => ['in_app', 'ical'],
            'notes' => 'Check in on London launch metrics.',
        ]);

        $created->assertStatus(201)
            ->assertJsonPath('data.reminder.title', 'Ask Sarah how her product launch went')
            ->assertJsonPath('data.reminder.status', 'pending')
            ->assertJsonPath('data.reminder.contact.full_name', 'Sarah Jenkins');

        $reminderId = $created->json('data.reminder.id');

        // Show
        $this->withToken($token)->getJson('/api/v1/reminders/'.$reminderId)
            ->assertOk()
            ->assertJsonPath('data.reminder.remind_time', '09:30');

        // Update
        $this->withToken($token)->patchJson('/api/v1/reminders/'.$reminderId, [
            'title' => 'Send launch congrats note to Sarah',
            'remind_date' => '2026-12-11',
        ])->assertOk()
            ->assertJsonPath('data.reminder.title', 'Send launch congrats note to Sarah')
            ->assertJsonPath('data.reminder.remind_date', '2026-12-11');

        // Complete one-time reminder
        $this->withToken($token)->postJson('/api/v1/reminders/'.$reminderId.'/complete')
            ->assertOk()
            ->assertJsonPath('data.advanced', false)
            ->assertJsonPath('data.reminder.status', 'completed');

        // Reopen
        $this->withToken($token)->postJson('/api/v1/reminders/'.$reminderId.'/reopen')
            ->assertOk()
            ->assertJsonPath('data.reminder.status', 'pending')
            ->assertJsonPath('data.reminder.completed_at', null);

        // Dismiss
        $this->withToken($token)->postJson('/api/v1/reminders/'.$reminderId.'/dismiss')
            ->assertOk()
            ->assertJsonPath('data.reminder.status', 'dismissed');

        // Delete
        $this->withToken($token)->deleteJson('/api/v1/reminders/'.$reminderId)
            ->assertOk();

        $this->assertDatabaseMissing('reminders', ['id' => $reminderId]);
    }

    public function test_completing_recurring_reminder_advances_to_next_occurrence(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $contact = Contact::query()->create(['full_name' => 'Adaeze Okafor']);

        $yearly = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'Custom Milestone',
            'title' => 'Founders Dinner Anniversary',
            'remind_date' => '2026-12-08',
            'recurrence' => 'yearly',
            'status' => 'pending',
        ]);

        $monthly = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'Custom Milestone',
            'title' => 'Monthly Syndicate Check',
            'remind_date' => '2026-12-08',
            'recurrence' => 'monthly',
            'status' => 'pending',
        ]);

        $quarterly = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'Custom Milestone',
            'title' => 'Quarterly Advisory Review',
            'remind_date' => '2026-12-08',
            'recurrence' => 'quarterly',
            'status' => 'pending',
        ]);

        $this->withToken($token)->postJson('/api/v1/reminders/'.$yearly->id.'/complete')
            ->assertOk()
            ->assertJsonPath('data.advanced', true)
            ->assertJsonPath('data.next_date', '2027-12-08')
            ->assertJsonPath('data.reminder.status', 'pending');

        $this->withToken($token)->postJson('/api/v1/reminders/'.$monthly->id.'/complete')
            ->assertOk()
            ->assertJsonPath('data.advanced', true)
            ->assertJsonPath('data.next_date', '2027-01-08')
            ->assertJsonPath('data.reminder.status', 'pending');

        $this->withToken($token)->postJson('/api/v1/reminders/'.$quarterly->id.'/complete')
            ->assertOk()
            ->assertJsonPath('data.advanced', true)
            ->assertJsonPath('data.next_date', '2027-03-08')
            ->assertJsonPath('data.reminder.status', 'pending');
    }

    public function test_unified_reminders_feed_filters_and_ics_export(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $adaeze = Contact::query()->create([
            'full_name' => 'Adaeze Okafor',
            'birthday' => '1992-12-08',
            'anniversary' => '2020-12-14',
        ]);

        Reminder::query()->create([
            'contact_id' => $adaeze->id,
            'type' => 'Custom Milestone',
            'title' => 'Send Founders Gift',
            'remind_date' => '2026-12-05', // 3d overdue
            'recurrence' => 'none',
            'channels' => ['in_app', 'ical'],
            'status' => 'pending',
        ]);

        Reminder::query()->create([
            'contact_id' => $adaeze->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Archived Task',
            'remind_date' => '2026-12-01',
            'recurrence' => 'none',
            'status' => 'completed',
            'completed_at' => now()->subDays(2),
        ]);

        Interaction::query()->create([
            'contact_id' => $adaeze->id,
            'type' => 'Meeting',
            'occurred_at' => '2026-12-01 10:00:00',
            'summary' => 'New Project',
            'notes' => 'Discussed Q1 launch.',
            'followup_date' => '2026-12-10',
            'followup_note' => 'Share Q1 Brief',
        ]);

        // Unified upcoming feed returns overdue custom reminder, today's birthday, interaction followup (2d), anniversary (6d)
        $list = $this->withToken($token)->getJson('/api/v1/reminders?view=upcoming');
        $list->assertOk()
            ->assertJsonPath('data.summary.overdue', 1)
            ->assertJsonPath('data.summary.today', 1)
            ->assertJsonPath('data.summary.this_week', 3)
            ->assertJsonPath('data.summary.badge_count', 1)
            ->assertJsonPath('data.summary.badge_variant', 'overdue')
            ->assertJsonPath('data.summary.completed', 1)
            ->assertJsonPath('data.pagination.total', 4);

        $items = $list->json('data.items');
        $this->assertSame('Send Founders Gift', $items[0]['title']);
        $this->assertSame('34th Birthday', $items[1]['title']);
        $this->assertSame('Share Q1 Brief', $items[2]['title']);
        $this->assertSame('6th Anniversary', $items[3]['title']);

        // Source & view filters
        $this->withToken($token)->getJson('/api/v1/reminders?view=overdue')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.title', 'Send Founders Gift');

        $this->withToken($token)->getJson('/api/v1/reminders?view=completed')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.title', 'Archived Task');

        $this->withToken($token)->getJson('/api/v1/reminders?view=all&source=contact_dates')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);

        $this->withToken($token)->getJson('/api/v1/reminders?view=all&source=followup&q=Q1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.title', 'Share Q1 Brief');

        // Pagination slices & metadata on reminders
        $this->withToken($token)->getJson('/api/v1/reminders?view=upcoming&per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 4)
            ->assertJsonPath('data.pagination.per_page', 2)
            ->assertJsonPath('data.pagination.current_page', 1)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonPath('data.pagination.from', 1)
            ->assertJsonPath('data.pagination.to', 2)
            ->assertJsonCount(2, 'data.items');

        $this->withToken($token)->getJson('/api/v1/reminders?view=upcoming&per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.from', 3)
            ->assertJsonPath('data.pagination.to', 4)
            ->assertJsonCount(2, 'data.items');

        // ICS calendar feed
        $ics = $this->withToken($token)->get('/api/v1/reminders/calendar.ics');
        $ics->assertOk();
        $this->assertStringContainsString('text/calendar', strtolower((string) $ics->headers->get('Content-Type')));
        $body = $ics->getContent();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $body);
        $this->assertStringContainsString('BEGIN:VEVENT', $body);
        $this->assertStringContainsString('Send Founders Gift', $body);
        $this->assertStringContainsString('34th Birthday', $body);
        $this->assertStringContainsString('Share Q1 Brief', $body);
        $this->assertStringNotContainsString('Archived Task', $body);
    }

    public function test_reconnect_queue_lists_prioritizes_and_filters_contacts(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $family = Circle::query()->create(['name' => 'Family', 'slug' => 'family', 'cadence_days' => 14, 'sort_order' => 1]);
        $work = Circle::query()->create(['name' => 'Work', 'slug' => 'work', 'cadence_days' => 60, 'sort_order' => 2]);

        $chidi = Contact::query()->create([
            'full_name' => 'Chidi Nwosu',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-02', // 6d overdue
        ]);
        $chidi->circles()->sync([$family->id]);

        $david = Contact::query()->create([
            'full_name' => 'David Mensah',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-08', // due today
        ]);
        $david->circles()->sync([$work->id]);

        $kemi = Contact::query()->create([
            'full_name' => 'Kemi Adeyemi',
            'cadence_enabled' => true,
            'cadence_mode' => 'custom',
            'cadence_days' => 30,
            'next_checkin_date' => '2026-12-12', // due in 4d, snoozed
            'snoozed_until' => '2026-12-12',
            'snooze_reason' => 'Travelling',
        ]);
        $kemi->circles()->sync([$work->id]);

        $adaeze = Contact::query()->create([
            'full_name' => 'Adaeze Okafor',
            'cadence_enabled' => true,
            'cadence_mode' => 'custom',
            'cadence_days' => 30,
            'next_checkin_date' => '2026-12-28', // on track
        ]);

        $emeka = Contact::query()->create([
            'full_name' => 'Emeka Obi',
            'cadence_enabled' => false, // paused
        ]);

        $due = $this->withToken($token)->getJson('/api/v1/reconnect?status=due');
        $due->assertOk()
            ->assertJsonPath('data.summary.total_due', 3)
            ->assertJsonPath('data.summary.overdue', 1)
            ->assertJsonPath('data.summary.due_today', 1)
            ->assertJsonPath('data.summary.due_this_week', 2)
            ->assertJsonPath('data.summary.upcoming_7d', 2)
            ->assertJsonPath('data.summary.badge_count', 1)
            ->assertJsonPath('data.summary.badge_variant', 'overdue')
            ->assertJsonPath('data.summary.snoozed', 1)
            ->assertJsonPath('data.summary.on_track', 1)
            ->assertJsonPath('data.summary.paused', 1)
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.items.0.full_name', 'Chidi Nwosu')
            ->assertJsonPath('data.items.1.full_name', 'David Mensah')
            ->assertJsonPath('data.items.2.full_name', 'Kemi Adeyemi');

        $this->withToken($token)->getJson('/api/v1/reconnect?status=upcoming')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.items.0.full_name', 'David Mensah')
            ->assertJsonPath('data.items.1.full_name', 'Kemi Adeyemi');

        $this->withToken($token)->getJson('/api/v1/reconnect?status=snoozed')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.snooze_reason', 'Travelling');

        $this->withToken($token)->getJson('/api/v1/reconnect?status=paused')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.full_name', 'Emeka Obi');

        $this->withToken($token)->getJson('/api/v1/reconnect?status=all_active&circle_id='.$work->id)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);

        // Pagination slices & metadata on reconnect queue
        $this->withToken($token)->getJson('/api/v1/reconnect?status=due&per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.pagination.per_page', 2)
            ->assertJsonPath('data.pagination.current_page', 1)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonPath('data.pagination.from', 1)
            ->assertJsonPath('data.pagination.to', 2)
            ->assertJsonCount(2, 'data.items');

        $this->withToken($token)->getJson('/api/v1/reconnect?status=due&per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.from', 3)
            ->assertJsonPath('data.pagination.to', 3)
            ->assertJsonCount(1, 'data.items');
    }

    public function test_logging_checkin_creates_interaction_resets_cadence_and_updates_dashboard(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $family = Circle::query()->create(['name' => 'Family', 'slug' => 'family', 'cadence_days' => 14, 'sort_order' => 1]);
        $chidi = Contact::query()->create([
            'full_name' => 'Chidi Nwosu',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-01',
            'snoozed_until' => '2026-12-09',
            'snooze_reason' => 'Travelling',
        ]);
        $chidi->circles()->sync([$family->id]);

        // Before check-in: 1 reconnect due
        $this->withToken($token)->getJson('/api/v1/dashboard/reconnect-stat')
            ->assertOk()
            ->assertJsonPath('data.reconnect_stat.value', 1);

        // Log check-in
        $res = $this->withToken($token)->postJson('/api/v1/reconnect/checkins', [
            'contact_id' => $chidi->id,
            'mode' => 'checkin',
            'method' => 'Phone Call',
            'checked_in_at' => '2026-12-08',
            'note' => 'Great catch-up on holiday plans.',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.item.next_checkin_date', '2026-12-22')
            ->assertJsonPath('data.item.snoozed_until', null)
            ->assertJsonPath('data.item.snooze_reason', null)
            ->assertJsonPath('data.item.status', 'on_track')
            ->assertJsonPath('data.interaction.type', 'Call')
            ->assertJsonPath('data.interaction.summary', 'Keep-in-Touch Check-In');

        $fresh = $chidi->fresh();
        $this->assertSame('2026-12-22', $fresh->next_checkin_date?->format('Y-m-d'));
        $this->assertNull($fresh->snoozed_until);
        $this->assertNotNull($fresh->last_contacted_at);

        // After check-in: 0 reconnect due
        $this->withToken($token)->getJson('/api/v1/dashboard/reconnect-stat')
            ->assertOk()
            ->assertJsonPath('data.reconnect_stat.value', 0);
    }

    public function test_snoozing_and_updating_cadence_updates_queue_and_dashboard(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $contact = Contact::query()->create([
            'full_name' => 'Tunde Bakare',
            'cadence_enabled' => true,
            'cadence_mode' => 'custom',
            'cadence_days' => 21,
            'next_checkin_date' => '2026-12-05',
        ]);

        // Past custom snooze date rejected
        $this->withToken($token)->postJson('/api/v1/reconnect/checkins', [
            'contact_id' => $contact->id,
            'mode' => 'snooze',
            'snooze_duration' => 'custom',
            'snooze_until' => '2026-12-01',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['snooze_until']);

        // Snooze for 1_week -> 2026-12-15
        $this->withToken($token)->postJson('/api/v1/reconnect/checkins', [
            'contact_id' => $contact->id,
            'mode' => 'snooze',
            'snooze_duration' => '1_week',
            'snooze_reason' => 'Conference week',
        ])->assertOk()
            ->assertJsonPath('data.item.next_checkin_date', '2026-12-15')
            ->assertJsonPath('data.item.snoozed_until', '2026-12-15')
            ->assertJsonPath('data.item.snooze_reason', 'Conference week')
            ->assertJsonPath('data.item.is_snoozed', true);

        // Pause cadence
        $this->withToken($token)->patchJson('/api/v1/reconnect/'.$contact->id.'/cadence', [
            'cadence_enabled' => false,
        ])->assertOk()
            ->assertJsonPath('data.item.cadence_enabled', false)
            ->assertJsonPath('data.item.status', 'paused')
            ->assertJsonPath('data.item.snoozed_until', null);

        // Resume cadence
        $this->withToken($token)->patchJson('/api/v1/reconnect/'.$contact->id.'/cadence', [
            'cadence_enabled' => true,
            'next_checkin_date' => '2026-12-08',
        ])->assertOk()
            ->assertJsonPath('data.item.cadence_enabled', true)
            ->assertJsonPath('data.item.status', 'due_today');

        // Custom reminder created for today surfaces on Dashboard highlight & upcoming feed
        $this->withToken($token)->postJson('/api/v1/reminders', [
            'contact_id' => $contact->id,
            'type' => 'Custom Milestone',
            'title' => 'Lagos Fintech Demo Day',
            'remind_date' => '2026-12-08',
        ])->assertStatus(201);

        $this->withToken($token)->getJson('/api/v1/dashboard/stats')
            ->assertOk()
            ->assertJsonPath('data.highlight.badge', 'Today')
            ->assertJsonPath('data.highlight.text', 'Tunde Bakare — Lagos Fintech Demo Day today')
            ->assertJsonPath('data.upcoming_items.0.title', 'Tunde Bakare — Lagos Fintech Demo Day');
    }

    public function test_authenticated_reminders_and_reconnect_web_pages_render_live_views(): void
    {
        $token = $this->signInOwner();

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/reminders')
            ->assertOk()
            ->assertSee('id="reminders-page"', false)
            ->assertSee('id="sidebar-reminders-badge"', false)
            ->assertSee('id="reminders-tab-overdue-badge"', false)
            ->assertSee('id="reminders-tab-week-badge"', false)
            ->assertSee('data-default-per-page="8"', false)
            ->assertSee('id="reminders-pagination"', false)
            ->assertSee('data-reminders-endpoint="/api/v1/reminders"', false)
            ->assertSee('assets/js/ppn-reminders.js', false)
            ->assertDontSee('coming soon');

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/reconnect')
            ->assertOk()
            ->assertSee('id="reconnect-page"', false)
            ->assertSee('data-default-per-page="8"', false)
            ->assertSee('id="reconnect-pagination"', false)
            ->assertSee('data-reconnect-status="upcoming"', false)
            ->assertSee('id="reconnect-tab-overdue-badge"', false)
            ->assertSee('id="reconnect-tab-upcoming-badge"', false)
            ->assertSee('data-reconnect-status="recent_checkins"', false)
            ->assertSee('data-reconnect-endpoint="/api/v1/reconnect"', false)
            ->assertSee('assets/js/ppn-reconnect.js', false)
            ->assertDontSee('id="reconnect-recent-checkins-card"', false)
            ->assertDontSee('coming soon');
    }

    public function test_short_cadence_contact_clears_due_queue_and_populates_recent_checkins(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $weeklyCircle = Circle::query()->create([
            'name' => 'Test Circle',
            'slug' => 'test-circle',
            'cadence_days' => 7,
            'sort_order' => 1,
        ]);

        $dayeyi = Contact::query()->create([
            'full_name' => 'DAyeyi Djan',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-08',
        ]);
        $dayeyi->circles()->sync([$weeklyCircle->id]);

        $noCadence = Contact::query()->create([
            'full_name' => 'No Cadence Contact',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => null,
        ]);

        // Initially DAyeyi Djan is due today
        $this->withToken($token)->getJson('/api/v1/reconnect?status=due')
            ->assertOk()
            ->assertJsonPath('data.summary.total_due', 1)
            ->assertJsonPath('data.items.0.full_name', 'DAyeyi Djan');

        $this->withToken($token)->getJson('/api/v1/dashboard/reconnect-stat')
            ->assertOk()
            ->assertJsonPath('data.reconnect_stat.value', 1);

        // Log check-in today -> moves to 2026-12-15 (on_track) and clears Due Now + Reconnect Due immediately
        $this->withToken($token)->postJson('/api/v1/reconnect/checkins', [
            'contact_id' => $dayeyi->id,
            'mode' => 'checkin',
            'method' => 'Phone Call',
            'checked_in_at' => '2026-12-08',
            'note' => 'Quick catch-up',
        ])->assertStatus(201)
            ->assertJsonPath('data.item.next_checkin_date', '2026-12-15')
            ->assertJsonPath('data.item.status', 'on_track');

        $this->withToken($token)->getJson('/api/v1/reconnect?status=due')
            ->assertOk()
            ->assertJsonPath('data.summary.total_due', 0)
            ->assertJsonPath('data.summary.upcoming_7d', 1)
            ->assertJsonPath('data.summary.badge_count', 1)
            ->assertJsonPath('data.summary.badge_variant', 'upcoming')
            ->assertJsonPath('data.recent_checkins.0.contact_name', 'DAyeyi Djan');

        $this->withToken($token)->getJson('/api/v1/reconnect?status=upcoming')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.full_name', 'DAyeyi Djan');

        $this->withToken($token)->getJson('/api/v1/dashboard/reconnect-stat')
            ->assertOk()
            ->assertJsonPath('data.reconnect_stat.value', 0)
            ->assertJsonPath('data.reconnect_stat.upcoming_7d_count', 1)
            ->assertJsonPath('data.reconnect_stat.badge_count', 1)
            ->assertJsonPath('data.reconnect_stat.badge_variant', 'upcoming');

        // Logging a backdated check-in (yesterday) does NOT regress next_checkin_date backward
        $this->withToken($token)->postJson('/api/v1/reconnect/checkins', [
            'contact_id' => $dayeyi->id,
            'mode' => 'checkin',
            'method' => 'Phone Call',
            'checked_in_at' => '2026-12-07',
            'note' => 'Backdated call',
        ])->assertStatus(201)
            ->assertJsonPath('data.item.next_checkin_date', '2026-12-15')
            ->assertJsonPath('data.item.status', 'on_track');

        // Logging a check-in for a contact without a cadence explains it clearly and records in recent_checkins
        $noCadenceRes = $this->withToken($token)->postJson('/api/v1/reconnect/checkins', [
            'contact_id' => $noCadence->id,
            'mode' => 'checkin',
            'method' => 'Phone Call',
            'checked_in_at' => '2026-12-08',
            'note' => 'Ad-hoc check-in',
        ])->assertStatus(201);

        $this->assertStringContainsString('assign a circle or custom cadence', (string) $noCadenceRes->json('message'));

        $this->withToken($token)->getJson('/api/v1/reconnect?status=due')
            ->assertOk()
            ->assertJsonPath('data.recent_checkins.0.contact_name', 'No Cadence Contact');

        // Recent Check-Ins tab returns all 3 check-ins in items and supports search + circle filtering
        $this->withToken($token)->getJson('/api/v1/reconnect?status=recent_checkins')
            ->assertOk()
            ->assertJsonPath('data.summary.recent_checkins', 3)
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.items.0.entry_kind', 'checkin')
            ->assertJsonPath('data.items.0.contact_name', 'No Cadence Contact');

        $this->withToken($token)->getJson('/api/v1/reconnect?status=recent_checkins&circle_id='.$weeklyCircle->id)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);

        $this->withToken($token)->getJson('/api/v1/reconnect?status=recent_checkins&q=Backdated')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.notes', 'Backdated call');
    }
}
