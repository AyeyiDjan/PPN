<?php

namespace Tests\Feature\Api\V1;

use App\Models\ApiToken;
use App\Models\Circle;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Relationship;
use App\Services\OwnerProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'MyPrivate!Network#2026';

    private const ENDPOINTS = [
        '/api/v1/dashboard/stats',
        '/api/v1/dashboard/highlight',
        '/api/v1/dashboard/contacts-stat',
        '/api/v1/dashboard/reconnect-stat',
        '/api/v1/dashboard/activity',
        '/api/v1/dashboard/upcoming',
        '/api/v1/dashboard/circles-overview',
        '/api/v1/dashboard/network-breakdown',
    ];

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

    public function test_dashboard_endpoints_require_unlocked_authentication(): void
    {
        foreach (self::ENDPOINTS as $endpoint) {
            $this->getJson($endpoint)->assertStatus(401);
        }

        $token = $this->signInOwner();
        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        foreach (self::ENDPOINTS as $endpoint) {
            $this->withToken($token)->getJson($endpoint)->assertStatus(423);
        }
    }

    public function test_dashboard_endpoints_handle_empty_database_cleanly(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $stats = $this->withToken($token)->getJson('/api/v1/dashboard/stats');
        $stats->assertOk()
            ->assertJsonPath('data.date_range.start_date', '2026-11-08')
            ->assertJsonPath('data.date_range.end_date', '2026-12-08')
            ->assertJsonPath('data.date_range.is_custom', false)
            ->assertJsonPath('data.highlight.badge', 'Today')
            ->assertJsonPath('data.highlight.today_count', 0)
            ->assertJsonPath('data.contacts_stat.value', 0)
            ->assertJsonPath('data.contacts_stat.trend', 'No new contacts this month')
            ->assertJsonPath('data.reconnect_stat.value', 0)
            ->assertJsonPath('data.reconnect_stat.upcoming_7d_count', 0)
            ->assertJsonPath('data.reconnect_stat.badge_count', 0)
            ->assertJsonPath('data.reconnect_stat.badge_variant', 'none')
            ->assertJsonPath('data.reconnect_stat.trend', 'All caught up')
            ->assertJsonPath('data.reconnect_stat.trend_direction', 'up')
            ->assertJsonPath('data.activity_chart.headline', '0 Interactions')
            ->assertJsonPath('data.activity_chart.total_interactions', 0)
            ->assertJsonPath('data.upcoming_items', [])
            ->assertJsonPath('data.circles_overview.0.label', 'Overdue Check-Ins')
            ->assertJsonPath('data.circles_overview.0.count', 0)
            ->assertJsonPath('data.network_donut.is_empty', true)
            ->assertJsonPath('data.network_donut.total_value', '0')
            ->assertJsonPath('data.network_donut.series', [0, 0, 0]);

        $this->assertCount(12, $stats->json('data.contacts_stat.sparkline'));
        $this->assertSame(array_fill(0, 12, 0), $stats->json('data.contacts_stat.sparkline'));
        $this->assertCount(12, $stats->json('data.reconnect_stat.sparkline'));
        $this->assertSame(array_fill(0, 12, 0), $stats->json('data.reconnect_stat.sparkline'));
        $this->assertCount(8, $stats->json('data.activity_chart.categories'));
        $this->assertSame(array_fill(0, 8, 0), $stats->json('data.activity_chart.series_a'));
        $this->assertSame(array_fill(0, 8, 0), $stats->json('data.activity_chart.series_b'));

        foreach (self::ENDPOINTS as $endpoint) {
            $this->withToken($token)->getJson($endpoint)->assertOk();
        }
    }

    public function test_dashboard_stats_and_individual_endpoints_return_exact_database_metrics(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        // Circles
        $work = Circle::query()->create([
            'name' => 'Work',
            'slug' => 'work',
            'color' => '#22C55E',
            'cadence_days' => 60,
            'sort_order' => 1,
        ]);
        $family = Circle::query()->create([
            'name' => 'Family',
            'slug' => 'family',
            'color' => '#072F1F',
            'cadence_days' => 14,
            'sort_order' => 2,
        ]);
        $friends = Circle::query()->create([
            'name' => 'Close Friends',
            'slug' => 'close-friends',
            'color' => '#B4F105',
            'cadence_days' => 30,
            'sort_order' => 3,
        ]);

        // 1. Birthday today (turns 34 on 2026-12-08), created before window, not overdue
        $adaeze = Contact::query()->create([
            'full_name' => 'Adaeze Okafor',
            'company' => 'Paystack Partners',
            'birthday' => '1992-12-08',
            'cadence_enabled' => true,
            'cadence_mode' => 'custom',
            'cadence_days' => 30,
            'next_checkin_date' => '2026-12-25',
        ]);
        $adaeze->forceFill(['created_at' => Carbon::parse('2026-10-01 09:00:00')])->save();
        $adaeze->circles()->sync([$friends->id, $work->id]);
        $adaeze->addresses()->create(['label' => 'Home', 'city' => 'Lagos', 'country' => 'Nigeria']);

        // 2. Explicit overdue check-in (5d overdue: 2026-12-03), created before window
        $chidi = Contact::query()->create([
            'full_name' => 'Chidi Nwosu',
            'company' => 'Foster Studio',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-03',
        ]);
        $chidi->forceFill(['created_at' => Carbon::parse('2026-10-05 09:00:00')])->save();
        $chidi->circles()->sync([$family->id]);
        $chidi->addresses()->create(['label' => 'Home', 'city' => 'London', 'country' => 'UK']);

        // 3. Fallback circle-cadence overdue contact (null next_checkin_date, last_contacted 2026-11-10 + 14d Family = 2026-11-24 -> 14d overdue)
        $ngozi = Contact::query()->create([
            'full_name' => 'Ngozi Eze',
            'company' => 'Nisa Premier',
            'anniversary' => '2016-12-14', // 6 days away -> counts as milestone this week
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => null,
            'last_contacted_at' => Carbon::parse('2026-11-10 12:00:00'),
        ]);
        $ngozi->forceFill(['created_at' => Carbon::parse('2026-11-12 09:00:00')])->save(); // inside 30d window
        $ngozi->circles()->sync([$family->id]);
        $ngozi->addresses()->create(['label' => 'Home', 'city' => 'Abuja', 'country' => 'Nigeria']);

        // 4. Due this week check-in (2026-12-10 -> Due in 2d), created inside window
        $david = Contact::query()->create([
            'full_name' => 'David Mensah',
            'company' => 'Accra Ventures',
            'birthday' => '1985-12-12', // 4 days away -> milestone this week
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-10',
        ]);
        $david->forceFill(['created_at' => Carbon::parse('2026-11-20 09:00:00')])->save();
        $david->circles()->sync([$work->id]);

        // 5. Cadence disabled contact with past date — must NOT count as reconnect due
        $kemi = Contact::query()->create([
            'full_name' => 'Kemi Adeyemi',
            'company' => 'MonieLabs',
            'cadence_enabled' => false,
            'next_checkin_date' => '2026-11-01',
        ]);
        $kemi->forceFill(['created_at' => Carbon::parse('2026-12-01 09:00:00')])->save();
        $kemi->circles()->sync([$work->id]);

        // Interactions across months (8 months = May..Dec 2026)
        // Nov 2026: 1 Call (series_a +1, series_b +1), 1 General Note (series_a +1, series_b +0)
        Interaction::query()->create([
            'contact_id' => $adaeze->id,
            'type' => 'Call',
            'occurred_at' => Carbon::parse('2026-11-15 10:00:00'),
            'summary' => 'Monthly catchup',
            'notes' => 'Discussed product roadmap.',
        ]);
        Interaction::query()->create([
            'contact_id' => $kemi->id,
            'type' => 'General Note',
            'occurred_at' => Carbon::parse('2026-11-22 15:00:00'),
            'summary' => 'Conference note',
            'notes' => 'Met briefly at UX forum.',
        ]);

        // Dec 2026: 2 Meetings (series_a +2, series_b +2), 1 Email with followup_date in 3 days (series_a +1, series_b +1)
        Interaction::query()->create([
            'contact_id' => $david->id,
            'type' => 'Meeting',
            'occurred_at' => Carbon::parse('2026-12-02 11:00:00'),
            'summary' => 'Accra advisory sync',
            'notes' => 'Reviewed deal flow.',
        ]);
        Interaction::query()->create([
            'contact_id' => $chidi->id,
            'type' => 'Meeting',
            'occurred_at' => Carbon::parse('2026-12-04 16:00:00'),
            'summary' => 'Architecture studio tour',
            'notes' => 'Saw new studio plans.',
        ]);
        Interaction::query()->create([
            'contact_id' => $adaeze->id,
            'type' => 'Email',
            'occurred_at' => Carbon::parse('2026-12-06 09:30:00'),
            'summary' => 'Lagos launch',
            'notes' => 'Ask about launch numbers.',
            'followup_date' => '2026-12-11',
            'followup_note' => 'Lagos Launch Follow-Up',
        ]);

        // Relationships: 2 Professional, 1 Family, 1 Social, 1 Custom (owner link) = 5 total
        $r1 = Relationship::query()->create([
            'is_owner_link' => false,
            'from_contact_id' => $adaeze->id,
            'to_contact_id' => $david->id,
            'category' => 'Professional',
            'label' => 'Business Partner',
            'reciprocal' => 'Business Partner',
        ]);
        $r1->forceFill(['created_at' => Carbon::parse('2026-12-03 10:00:00')])->save();

        $r2 = Relationship::query()->create([
            'is_owner_link' => false,
            'from_contact_id' => $david->id,
            'to_contact_id' => $kemi->id,
            'category' => 'Professional',
            'label' => 'Colleague',
            'reciprocal' => 'Colleague',
        ]);
        $r2->forceFill(['created_at' => Carbon::parse('2026-11-18 10:00:00')])->save();

        $r3 = Relationship::query()->create([
            'is_owner_link' => false,
            'from_contact_id' => $chidi->id,
            'to_contact_id' => $ngozi->id,
            'category' => 'Family',
            'label' => 'Sibling',
            'reciprocal' => 'Sibling',
        ]);
        $r3->forceFill(['created_at' => Carbon::parse('2026-10-10 10:00:00')])->save();

        $r4 = Relationship::query()->create([
            'is_owner_link' => false,
            'from_contact_id' => $adaeze->id,
            'to_contact_id' => $kemi->id,
            'category' => 'Social',
            'label' => 'Close Friend',
            'reciprocal' => 'Close Friend',
        ]);
        $r4->forceFill(['created_at' => Carbon::parse('2026-12-07 10:00:00')])->save();

        $r5 = Relationship::query()->create([
            'is_owner_link' => true,
            'from_contact_id' => null,
            'to_contact_id' => $adaeze->id,
            'category' => 'Custom',
            'label' => 'Syndicate Co-Lead',
            'reciprocal' => 'Syndicate Co-Lead',
        ]);
        $r5->forceFill(['created_at' => Carbon::parse('2026-12-08 09:00:00')])->save();

        $stats = $this->withToken($token)->getJson('/api/v1/dashboard/stats');
        $stats->assertOk()
            ->assertJsonPath('data.highlight.badge', 'Today')
            ->assertJsonPath('data.highlight.date', 'Dec 8th 2026')
            ->assertJsonPath('data.highlight.text', 'Adaeze Okafor turns 34 today — 3 more milestones this week')
            ->assertJsonPath('data.highlight.today_count', 1)
            ->assertJsonPath('data.highlight.week_count', 4)
            ->assertJsonPath('data.highlight.overdue_count', 2)
            ->assertJsonPath('data.contacts_stat.value', 5)
            ->assertJsonPath('data.contacts_stat.added_in_range', 3)
            ->assertJsonPath('data.contacts_stat.trend', '+3 added this month')
            ->assertJsonPath('data.reconnect_stat.value', 3)
            ->assertJsonPath('data.reconnect_stat.overdue_count', 2)
            ->assertJsonPath('data.reconnect_stat.due_this_week_count', 1)
            ->assertJsonPath('data.reconnect_stat.upcoming_7d_count', 1)
            ->assertJsonPath('data.reconnect_stat.badge_count', 2)
            ->assertJsonPath('data.reconnect_stat.badge_variant', 'overdue')
            ->assertJsonPath('data.reconnect_stat.trend', '2 overdue · 1 due this week')
            ->assertJsonPath('data.reconnect_stat.trend_direction', 'down')
            ->assertJsonPath('data.activity_chart.headline', '5 Interactions')
            ->assertJsonPath('data.activity_chart.total_interactions', 5)
            ->assertJsonPath('data.activity_chart.checkins_total', 4)
            ->assertJsonPath('data.activity_chart.links_total', 5)
            ->assertJsonPath('data.activity_chart.total_checkins_and_links', 9)
            ->assertJsonPath('data.activity_chart.change_percent', 50)
            ->assertJsonPath('data.activity_chart.trend', '+50% from last month')
            ->assertJsonPath('data.activity_chart.categories', ['May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'])
            ->assertJsonPath('data.activity_chart.series_a', [0, 0, 0, 0, 0, 0, 2, 3])
            ->assertJsonPath('data.activity_chart.series_b', [0, 0, 0, 0, 0, 1, 2, 6])
            ->assertJsonPath('data.network_donut.total_value', '5')
            ->assertJsonPath('data.network_donut.is_empty', false)
            ->assertJsonPath('data.network_donut.labels', ['Professional', 'Family', 'Social', 'Custom'])
            ->assertJsonPath('data.network_donut.counts', [2, 1, 1, 1])
            ->assertJsonPath('data.network_donut.series', [40, 20, 20, 20]);

        // Verify contacts sparkline starts at 2 and ends at 5
        $contactsSpark = $stats->json('data.contacts_stat.sparkline');
        $this->assertSame(2, $contactsSpark[0]);
        $this->assertSame(5, $contactsSpark[11]);

        // Verify reconnect sparkline tip equals reconnect_stat.value
        $reconnectSpark = $stats->json('data.reconnect_stat.sparkline');
        $this->assertSame(3, $reconnectSpark[11]);

        // Verify upcoming items urgency order:
        // 0: Adaeze birthday today
        // 1: Ngozi overdue check-in (14d overdue)
        // 2: Chidi overdue check-in (5d overdue)
        // 3: David due in 2d check-in
        // 4: Adaeze Lagos Launch Follow-Up in 3 days
        $upcoming = $stats->json('data.upcoming_items');
        $this->assertCount(5, $upcoming);
        $this->assertSame('Adaeze Okafor — 34th Birthday', $upcoming[0]['title']);
        $this->assertSame('Today', $upcoming[0]['badge']);
        $this->assertSame('Ngozi Eze — Overdue Check-In', $upcoming[1]['title']);
        $this->assertSame('14d overdue', $upcoming[1]['badge']);
        $this->assertSame('#checkinModal', $upcoming[1]['modal']);
        $this->assertSame('Chidi Nwosu — Overdue Check-In', $upcoming[2]['title']);
        $this->assertSame('5d overdue', $upcoming[2]['badge']);
        $this->assertSame('David Mensah — Cadence Check-In', $upcoming[3]['title']);
        $this->assertSame('Due in 2d', $upcoming[3]['badge']);
        $this->assertSame('Adaeze Okafor — Lagos Launch Follow-Up', $upcoming[4]['title']);
        $this->assertSame('In 3 days', $upcoming[4]['badge']);

        // Verify circles overview: Work (3), Family (2), Close Friends (1), Overdue Check-Ins (2)
        $circlesOverview = $stats->json('data.circles_overview');
        $this->assertCount(4, $circlesOverview);
        $this->assertSame('Work', $circlesOverview[0]['label']);
        $this->assertSame('3', $circlesOverview[0]['value']);
        $this->assertSame(100, $circlesOverview[0]['percent']);
        $this->assertSame('Family', $circlesOverview[1]['label']);
        $this->assertSame('2', $circlesOverview[1]['value']);
        $this->assertSame('Close Friends', $circlesOverview[2]['label']);
        $this->assertSame('1', $circlesOverview[2]['value']);
        $this->assertSame('Overdue Check-Ins', $circlesOverview[3]['label']);
        $this->assertSame('2', $circlesOverview[3]['value']);
        $this->assertSame('bg-brand-orange', $circlesOverview[3]['bar_class']);

        // Verify every individual endpoint matches the aggregated stats
        $this->withToken($token)->getJson('/api/v1/dashboard/highlight')
            ->assertOk()
            ->assertJsonPath('data.highlight', $stats->json('data.highlight'));

        $this->withToken($token)->getJson('/api/v1/dashboard/contacts-stat')
            ->assertOk()
            ->assertJsonPath('data.contacts_stat', $stats->json('data.contacts_stat'));

        $this->withToken($token)->getJson('/api/v1/dashboard/reconnect-stat')
            ->assertOk()
            ->assertJsonPath('data.reconnect_stat', $stats->json('data.reconnect_stat'));

        $this->withToken($token)->getJson('/api/v1/dashboard/activity')
            ->assertOk()
            ->assertJsonPath('data.activity_chart', $stats->json('data.activity_chart'));

        $this->withToken($token)->getJson('/api/v1/dashboard/upcoming')
            ->assertOk()
            ->assertJsonPath('data.upcoming_items', $stats->json('data.upcoming_items'))
            ->assertJsonPath('data.total', 5);

        $this->withToken($token)->getJson('/api/v1/dashboard/circles-overview')
            ->assertOk()
            ->assertJsonPath('data.circles_overview', $stats->json('data.circles_overview'))
            ->assertJsonPath('data.total_circles', 3)
            ->assertJsonPath('data.total_contacts', 5)
            ->assertJsonPath('data.overdue_checkins', 2);

        $this->withToken($token)->getJson('/api/v1/dashboard/network-breakdown')
            ->assertOk()
            ->assertJsonPath('data.network_donut', $stats->json('data.network_donut'));
    }

    public function test_dashboard_date_range_filtering_and_validation(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        // Validation errors
        $this->withToken($token)
            ->getJson('/api/v1/dashboard/stats?start_date=not-a-date')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['start_date']);

        $this->withToken($token)
            ->getJson('/api/v1/dashboard/activity?start_date=2026-12-10&end_date=2026-12-01')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['end_date']);

        // Seed contacts and interactions across ranges
        $c1 = Contact::query()->create(['full_name' => 'Early Contact']);
        $c1->forceFill(['created_at' => Carbon::parse('2026-09-10 10:00:00')])->save();

        $c2 = Contact::query()->create(['full_name' => 'Recent Contact']);
        $c2->forceFill(['created_at' => Carbon::parse('2026-12-05 10:00:00')])->save();

        $c3 = Contact::query()->create(['full_name' => 'Today Contact']);
        $c3->forceFill(['created_at' => Carbon::parse('2026-12-08 09:00:00')])->save();

        Interaction::query()->create([
            'contact_id' => $c1->id,
            'type' => 'Call',
            'occurred_at' => Carbon::parse('2026-11-28 10:00:00'),
            'notes' => 'Previous period call',
        ]);
        Interaction::query()->create([
            'contact_id' => $c2->id,
            'type' => 'Meeting',
            'occurred_at' => Carbon::parse('2026-12-05 14:00:00'),
            'notes' => 'Coffee in range',
        ]);
        Interaction::query()->create([
            'contact_id' => $c3->id,
            'type' => 'General Note',
            'occurred_at' => Carbon::parse('2026-12-07 18:00:00'),
            'notes' => 'Follow-up note',
        ]);

        // Daily granularity (<= 14 days): 2026-12-03 .. 2026-12-08 (6 days)
        // Previous 6 days: 2026-11-27 .. 2026-12-02 (1 interaction) -> current 2 vs prev 1 = +100%
        $daily = $this->withToken($token)
            ->getJson('/api/v1/dashboard/stats?start_date=2026-12-03&end_date=2026-12-08');
        $daily->assertOk()
            ->assertJsonPath('data.date_range.is_custom', true)
            ->assertJsonPath('data.contacts_stat.value', 3)
            ->assertJsonPath('data.contacts_stat.added_in_range', 2)
            ->assertJsonPath('data.contacts_stat.trend', '+2 added in range')
            ->assertJsonPath('data.activity_chart.granularity', 'daily')
            ->assertJsonPath('data.activity_chart.total_interactions', 2)
            ->assertJsonPath('data.activity_chart.change_percent', 100)
            ->assertJsonPath('data.activity_chart.trend', '+100% from previous period');
        $this->assertCount(6, $daily->json('data.activity_chart.categories'));

        // Weekly granularity (15..62 days): 2026-11-15 .. 2026-12-08
        $weekly = $this->withToken($token)
            ->getJson('/api/v1/dashboard/activity?start_date=2026-11-15&end_date=2026-12-08');
        $weekly->assertOk()
            ->assertJsonPath('data.activity_chart.granularity', 'weekly')
            ->assertJsonPath('data.activity_chart.total_interactions', 3);

        // Multi-month granularity (> 62 days): 2026-09-01 .. 2026-12-08
        $monthly = $this->withToken($token)
            ->getJson('/api/v1/dashboard/activity?start_date=2026-09-01&end_date=2026-12-08');
        $monthly->assertOk()
            ->assertJsonPath('data.activity_chart.granularity', 'monthly')
            ->assertJsonPath('data.activity_chart.categories', ['Sep', 'Oct', 'Nov', 'Dec'])
            ->assertJsonPath('data.activity_chart.series_a', [0, 0, 1, 2]);

        // Limit query parameters on upcoming & circles-overview
        Circle::query()->create(['name' => 'Alpha', 'slug' => 'alpha', 'sort_order' => 1]);
        Circle::query()->create(['name' => 'Beta', 'slug' => 'beta', 'sort_order' => 2]);
        Circle::query()->create(['name' => 'Gamma', 'slug' => 'gamma', 'sort_order' => 3]);

        $c1->forceFill(['birthday' => '1990-12-09'])->save();
        $c2->forceFill(['birthday' => '1991-12-10'])->save();
        $c3->forceFill(['birthday' => '1992-12-11'])->save();

        $this->withToken($token)
            ->getJson('/api/v1/dashboard/upcoming?limit=2')
            ->assertOk()
            ->assertJsonPath('data.limit', 2)
            ->assertJsonPath('data.total', 2);

        $circlesResp = $this->withToken($token)
            ->getJson('/api/v1/dashboard/circles-overview?circles_limit=2')
            ->assertOk()
            ->assertJsonPath('data.total_circles', 3);
        // 2 circles + 1 Overdue Check-Ins bar = 3 bars
        $this->assertCount(3, $circlesResp->json('data.circles_overview'));
    }

    public function test_custom_date_range_filters_all_homepage_stats_and_endpoints(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $work = Circle::query()->create(['name' => 'Work', 'slug' => 'work', 'cadence_days' => 30, 'sort_order' => 1]);
        $family = Circle::query()->create(['name' => 'Family', 'slug' => 'family', 'cadence_days' => 14, 'sort_order' => 2]);

        // Contact created in September with birthday in September & check-in overdue as of December
        $sept = Contact::query()->create([
            'full_name' => 'Sept Friend',
            'birthday' => '1990-09-15',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-01',
        ]);
        $sept->forceFill(['created_at' => Carbon::parse('2026-09-05 10:00:00')])->save();
        $sept->circles()->sync([$family->id]);

        // Contact created in early December with birthday in December & check-in on Dec 6
        $dec = Contact::query()->create([
            'full_name' => 'Dec Colleague',
            'birthday' => '1994-12-06',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-06',
        ]);
        $dec->forceFill(['created_at' => Carbon::parse('2026-12-04 10:00:00')])->save();
        $dec->circles()->sync([$work->id]);

        Interaction::query()->create([
            'contact_id' => $sept->id,
            'type' => 'Call',
            'occurred_at' => Carbon::parse('2026-09-12 10:00:00'),
            'notes' => 'Sept call',
            'followup_date' => '2026-09-20',
            'followup_note' => 'Sept follow-up',
        ]);

        Interaction::query()->create([
            'contact_id' => $dec->id,
            'type' => 'Meeting',
            'occurred_at' => Carbon::parse('2026-12-05 14:00:00'),
            'notes' => 'Dec meeting',
        ]);

        // 1 Professional link in September, 1 Social link in December
        $rSept = Relationship::query()->create([
            'is_owner_link' => false,
            'from_contact_id' => $sept->id,
            'to_contact_id' => $dec->id,
            'category' => 'Professional',
            'label' => 'Mentor',
            'reciprocal' => 'Mentee',
        ]);
        $rSept->forceFill(['created_at' => Carbon::parse('2026-09-10 10:00:00')])->save();

        $rDec = Relationship::query()->create([
            'is_owner_link' => false,
            'from_contact_id' => $dec->id,
            'to_contact_id' => $sept->id,
            'category' => 'Social',
            'label' => 'Friend',
            'reciprocal' => 'Friend',
        ]);
        $rDec->forceFill(['created_at' => Carbon::parse('2026-12-05 10:00:00')])->save();

        // Filter to September 2026 (2026-09-01 .. 2026-09-30): only Sept contact, Sept birthday + follow-up, 1 Family contact, 1 Professional link
        $septStats = $this->withToken($token)
            ->getJson('/api/v1/dashboard/stats?start_date=2026-09-01&end_date=2026-09-30');
        $septStats->assertOk()
            ->assertJsonPath('data.highlight.badge', 'Selected Range')
            ->assertJsonPath('data.highlight.featured_item.title', 'Sept Friend — 36th Birthday')
            ->assertJsonPath('data.contacts_stat.value', 1)
            ->assertJsonPath('data.contacts_stat.added_in_range', 1)
            ->assertJsonPath('data.reconnect_stat.value', 0)
            ->assertJsonPath('data.activity_chart.total_interactions', 1)
            ->assertJsonPath('data.circles_overview.0.label', 'Family')
            ->assertJsonPath('data.circles_overview.0.value', '1')
            ->assertJsonPath('data.circles_overview.1.label', 'Work')
            ->assertJsonPath('data.circles_overview.1.value', '0')
            ->assertJsonPath('data.network_donut.total_label', 'Links in Range')
            ->assertJsonPath('data.network_donut.total_value', '1')
            ->assertJsonPath('data.network_donut.counts', [1, 0, 0]);
        $this->assertCount(2, $septStats->json('data.upcoming_items'));
        $this->assertSame('Sept Friend — 36th Birthday', $septStats->json('data.upcoming_items.0.title'));
        $this->assertSame('Sept Friend — Sept follow-up', $septStats->json('data.upcoming_items.1.title'));

        // Filter to early December 2026 (2026-12-03 .. 2026-12-08): Dec birthday + Dec check-in, Work=1, Family=0, Social=1 link
        $decStats = $this->withToken($token)
            ->getJson('/api/v1/dashboard/stats?start_date=2026-12-03&end_date=2026-12-08');
        $decStats->assertOk()
            ->assertJsonPath('data.highlight.badge', 'Selected Range')
            ->assertJsonPath('data.highlight.featured_item.title', 'Dec Colleague — 32nd Birthday')
            ->assertJsonPath('data.contacts_stat.value', 2)
            ->assertJsonPath('data.contacts_stat.added_in_range', 1)
            ->assertJsonPath('data.reconnect_stat.value', 2)
            ->assertJsonPath('data.activity_chart.total_interactions', 1)
            ->assertJsonPath('data.circles_overview.0.label', 'Work')
            ->assertJsonPath('data.circles_overview.0.value', '1')
            ->assertJsonPath('data.circles_overview.1.label', 'Family')
            ->assertJsonPath('data.circles_overview.1.value', '0')
            ->assertJsonPath('data.network_donut.total_label', 'Links in Range')
            ->assertJsonPath('data.network_donut.total_value', '1')
            ->assertJsonPath('data.network_donut.counts', [0, 0, 1]);
        $this->assertCount(2, $decStats->json('data.upcoming_items'));

        // Individual endpoints accept the same date range parameters and match stats
        $this->withToken($token)
            ->getJson('/api/v1/dashboard/highlight?start_date=2026-09-01&end_date=2026-09-30')
            ->assertOk()
            ->assertJsonPath('data.highlight', $septStats->json('data.highlight'));

        $this->withToken($token)
            ->getJson('/api/v1/dashboard/upcoming?start_date=2026-09-01&end_date=2026-09-30')
            ->assertOk()
            ->assertJsonPath('data.upcoming_items', $septStats->json('data.upcoming_items'));

        $this->withToken($token)
            ->getJson('/api/v1/dashboard/circles-overview?start_date=2026-12-03&end_date=2026-12-08')
            ->assertOk()
            ->assertJsonPath('data.circles_overview', $decStats->json('data.circles_overview'));

        $this->withToken($token)
            ->getJson('/api/v1/dashboard/network-breakdown?start_date=2026-12-03&end_date=2026-12-08')
            ->assertOk()
            ->assertJsonPath('data.network_donut', $decStats->json('data.network_donut'));
    }

    public function test_authenticated_homepage_view_connects_to_dashboard_stats_api_without_hardcoded_stats(): void
    {
        $token = $this->signInOwner();

        $response = $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/');

        $response->assertOk()
            ->assertSee('id="dashboard-page"', false)
            ->assertSee('id="date-range-reset"', false)
            ->assertSee('data-stats-endpoint="/api/v1/dashboard/stats"', false)
            ->assertSee('id="sidebar-reconnect-badge"', false)
            ->assertSee('data-reconnect-stat-endpoint="/api/v1/dashboard/reconnect-stat"', false)
            ->assertDontSee('Adaeze Okafor turns 34')
            ->assertDontSee('214 Interactions')
            ->assertDontSee('November 5, 2026 - December 5, 2026');
    }
}
