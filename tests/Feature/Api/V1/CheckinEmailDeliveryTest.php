<?php

namespace Tests\Feature\Api\V1;

use App\Mail\CheckinReminderMail;
use App\Mail\WeeklyCheckinDigestMail;
use App\Models\CheckinEmailLog;
use App\Models\Circle;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\ContactPhone;
use App\Services\CheckinIcsService;
use App\Services\OwnerProvisioner;
use App\Services\ReconnectQueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Tests\TestCase;

class CheckinEmailDeliveryTest extends TestCase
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

    public function test_checkin_email_endpoints_require_unlocked_authentication(): void
    {
        $token = $this->signInOwner();
        $contact = Contact::query()->create([
            'full_name' => 'Adaeze Okafor',
            'cadence_enabled' => true,
            'next_checkin_date' => '2026-12-10',
        ]);

        $this->postJson('/api/v1/reconnect/send-weekly-digest')->assertStatus(401);
        $this->postJson('/api/v1/reconnect/'.$contact->id.'/send-email')->assertStatus(401);

        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        $this->withToken($token)->postJson('/api/v1/reconnect/send-weekly-digest')->assertStatus(423);
        $this->withToken($token)->postJson('/api/v1/reconnect/'.$contact->id.'/send-email')->assertStatus(423);
    }

    public function test_weekly_digest_sends_once_on_monday_morning_skips_empty_and_repeats_next_week(): void
    {
        Mail::fake();
        $this->signInOwner();

        // Empty week -> never sends even on Monday 08:00 (2026-12-07 is Monday)
        Carbon::setTestNow('2026-12-07 08:00:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertNothingSent();

        $overdue = Contact::query()->create([
            'full_name' => 'Chidi Nwosu',
            'cadence_enabled' => true,
            'cadence_mode' => 'custom',
            'cadence_days' => 14,
            'next_checkin_date' => '2026-12-04', // overdue by 3d
        ]);

        $thisWeek = Contact::query()->create([
            'full_name' => 'David Mensah',
            'cadence_enabled' => true,
            'cadence_mode' => 'custom',
            'cadence_days' => 30,
            'next_checkin_date' => '2026-12-10', // in 3 days
        ]);

        $nextMonth = Contact::query()->create([
            'full_name' => 'Tunde Bakare',
            'cadence_enabled' => true,
            'cadence_mode' => 'custom',
            'cadence_days' => 30,
            'next_checkin_date' => '2026-12-25', // > 7 days away
        ]);

        $paused = Contact::query()->create([
            'full_name' => 'Emeka Obi',
            'cadence_enabled' => false,
            'next_checkin_date' => '2026-12-09',
        ]);

        // Monday 07:59 -> before 08:00, not sent
        Carbon::setTestNow('2026-12-07 07:59:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertNothingSent();

        // Monday 08:00 -> sends 1 weekly list email containing overdue + next-7d contacts only
        Carbon::setTestNow('2026-12-07 08:00:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);

        Mail::assertSentCount(1);
        Mail::assertSent(WeeklyCheckinDigestMail::class, function (WeeklyCheckinDigestMail $mail) use ($overdue, $thisWeek, $nextMonth, $paused): bool {
            $overdueIds = array_column($mail->overdueItems, 'contact_id');
            $upcomingIds = array_column($mail->upcomingItems, 'contact_id');

            return $mail->hasTo('owner@ppn.local')
                && $mail->totalCount === 2
                && in_array($overdue->id, $overdueIds, true)
                && in_array($thisWeek->id, $upcomingIds, true)
                && ! in_array($nextMonth->id, $upcomingIds, true)
                && ! in_array($paused->id, $upcomingIds, true);
        });

        // Monday 08:01 & Tuesday 08:00 -> skipped (no duplicate for same ISO week)
        Carbon::setTestNow('2026-12-07 08:01:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Carbon::setTestNow('2026-12-08 08:00:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertSentCount(1);

        // Next Monday (2026-12-14 08:00) -> sends fresh weekly digest for new ISO week
        Carbon::setTestNow('2026-12-14 08:00:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertSentCount(2);
    }

    public function test_individual_checkin_reminders_send_day_of_one_hour_and_fifteen_mins_before_with_retries(): void
    {
        Mail::fake();
        $this->signInOwner();

        // 2026-12-08 is Tuesday (not weekly digest day)
        // Default check-in time (10:00): day_of at 08:00, 1_hour at 09:00, 15_mins at 09:45
        $defaultTimeContact = Contact::query()->create([
            'full_name' => 'Sarah Jenkins',
            'cadence_enabled' => true,
            'cadence_mode' => 'custom',
            'cadence_days' => 14,
            'next_checkin_date' => '2026-12-08',
            'next_checkin_time' => null,
        ]);

        // Custom check-in time (15:30): 1_hour at 14:30, 15_mins at 15:15
        $customTimeContact = Contact::query()->create([
            'full_name' => 'Kemi Adeyemi',
            'cadence_enabled' => true,
            'cadence_mode' => 'custom',
            'cadence_days' => 30,
            'next_checkin_date' => '2026-12-08',
            'next_checkin_time' => '15:30',
        ]);

        // Paused contact -> never sends
        $pausedContact = Contact::query()->create([
            'full_name' => 'Paused Contact',
            'cadence_enabled' => false,
            'next_checkin_date' => '2026-12-08',
            'next_checkin_time' => '10:00',
        ]);

        // 07:59 -> before 08:00, nothing sent
        Carbon::setTestNow('2026-12-08 07:59:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertNothingSent();

        // 08:00 -> day_of for both active contacts
        Carbon::setTestNow('2026-12-08 08:00:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertSentCount(2);
        Mail::assertSent(CheckinReminderMail::class, fn (CheckinReminderMail $m): bool => $m->contact->id === $defaultTimeContact->id
            && $m->kind === 'day_of'
            && str_contains($m->icsContent, 'METHOD:REQUEST'));

        // 09:00 -> 1_hour for defaultTimeContact (10:00 - 1h)
        Carbon::setTestNow('2026-12-08 09:00:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertSentCount(3);
        Mail::assertSent(CheckinReminderMail::class, fn (CheckinReminderMail $m): bool => $m->contact->id === $defaultTimeContact->id
            && $m->kind === '1_hour'
            && str_contains($m->envelope()->subject, 'In 1 hour:'));

        // 09:01 -> deduplicated
        Carbon::setTestNow('2026-12-08 09:01:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertSentCount(3);

        // Simulate failed 15_mins attempt -> retry at 09:45 succeeds and updates log to sent
        CheckinEmailLog::query()->create([
            'contact_id' => $defaultTimeContact->id,
            'kind' => CheckinEmailLog::KIND_FIFTEEN_MINS,
            'period_key' => '2026-12-08',
            'dedup_key' => "contact:{$defaultTimeContact->id}:15_mins:2026-12-08",
            'recipient_email' => 'owner@ppn.local',
            'status' => CheckinEmailLog::STATUS_FAILED,
            'error_message' => 'Temporary SMTP error',
        ]);

        Carbon::setTestNow('2026-12-08 09:45:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertSentCount(4);
        $this->assertDatabaseHas('checkin_email_logs', [
            'dedup_key' => "contact:{$defaultTimeContact->id}:15_mins:2026-12-08",
            'status' => 'sent',
            'error_message' => null,
        ]);

        // 14:30 -> 1_hour for customTimeContact (15:30 - 1h)
        Carbon::setTestNow('2026-12-08 14:30:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertSentCount(5);

        // 15:15 -> 15_mins for customTimeContact (15:30 - 15m)
        Carbon::setTestNow('2026-12-08 15:15:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertSentCount(6);

        // 15:31 (past start) -> unsent late contact is NOT sent
        $lateContact = Contact::query()->create([
            'full_name' => 'Late Contact',
            'cadence_enabled' => true,
            'next_checkin_date' => '2026-12-08',
            'next_checkin_time' => '15:30',
        ]);
        Carbon::setTestNow('2026-12-08 15:31:00');
        $this->artisan('checkins:send-emails')->assertExitCode(0);
        Mail::assertSentCount(6);
        $this->assertDatabaseMissing('checkin_email_logs', ['contact_id' => $lateContact->id]);
        $this->assertDatabaseMissing('checkin_email_logs', ['contact_id' => $pausedContact->id]);

        // Midnight-crossing check-in at 2026-12-09 00:10
        $midnightContact = Contact::query()->create([
            'full_name' => 'Midnight Contact',
            'cadence_enabled' => true,
            'next_checkin_date' => '2026-12-09',
            'next_checkin_time' => '00:10',
        ]);

        $this->artisan('checkins:send-emails', ['--now' => '2026-12-08 23:10'])
            ->assertExitCode(0);
        Mail::assertSentCount(7);
        $this->assertDatabaseHas('checkin_email_logs', [
            'contact_id' => $midnightContact->id,
            'kind' => '1_hour',
            'period_key' => '2026-12-09',
            'status' => 'sent',
        ]);

        $this->artisan('checkins:send-emails', ['--now' => '2026-12-08 23:55'])
            ->assertExitCode(0);
        Mail::assertSentCount(8);
        $this->assertDatabaseHas('checkin_email_logs', [
            'contact_id' => $midnightContact->id,
            'kind' => '15_mins',
            'period_key' => '2026-12-09',
            'status' => 'sent',
        ]);
    }

    public function test_manual_endpoints_and_next_checkin_time_persistence_work(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-12-08 12:00:00');
        $token = $this->signInOwner();

        // Empty queue -> weekly digest returns 422
        $this->withToken($token)->postJson('/api/v1/reconnect/send-weekly-digest')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'NO_CHECKINS_DUE');

        // Create contact via API with next_checkin_time
        $created = $this->withToken($token)->postJson('/api/v1/contacts', [
            'full_name' => 'Adaeze Okafor',
            'cadence_enabled' => true,
            'cadence_mode' => 'custom',
            'cadence_days' => 7,
            'next_checkin_date' => '2026-12-10',
            'next_checkin_time' => '14:45',
        ])->assertStatus(201)
            ->assertJsonPath('data.contact.next_checkin_time', '14:45')
            ->assertJsonPath('data.contact.effective_checkin_time', '14:45');

        $contactId = (int) $created->json('data.contact.id');

        // Invalid time rejected on cadence update
        $this->withToken($token)->patchJson('/api/v1/reconnect/'.$contactId.'/cadence', [
            'next_checkin_time' => '25:99',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['next_checkin_time']);

        // Valid cadence time update
        $this->withToken($token)->patchJson('/api/v1/reconnect/'.$contactId.'/cadence', [
            'next_checkin_time' => '16:15',
        ])->assertOk()
            ->assertJsonPath('data.item.next_checkin_time', '16:15')
            ->assertJsonPath('data.item.effective_checkin_time', '16:15');

        // Manual weekly digest sends cleanly
        $this->withToken($token)->postJson('/api/v1/reconnect/send-weekly-digest')
            ->assertOk()
            ->assertJsonPath('data.weekly_digest.sent', true)
            ->assertJsonPath('data.weekly_digest.count', 1);

        // Manual individual check-in email sends cleanly
        $this->withToken($token)->postJson('/api/v1/reconnect/'.$contactId.'/send-email')
            ->assertOk()
            ->assertJsonPath('data.email_delivery.sent', true)
            ->assertJsonPath('data.email_delivery.kind', 'manual');

        Mail::assertSentCount(2);

        // Paused contact returns 422 on manual send
        $this->withToken($token)->patchJson('/api/v1/reconnect/'.$contactId.'/cadence', [
            'cadence_enabled' => false,
        ])->assertOk();

        $this->withToken($token)->postJson('/api/v1/reconnect/'.$contactId.'/send-email')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'CHECKIN_NOT_SCHEDULED');
    }

    public function test_rendered_checkin_digest_and_individual_ics_mime_messages(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        config(['mail.default' => 'array']);
        $this->signInOwner();

        $circle = Circle::query()->create([
            'name' => 'Close Friends',
            'slug' => 'close-friends',
            'cadence_days' => 14,
            'sort_order' => 1,
        ]);

        $contact = Contact::query()->create([
            'full_name' => 'Ngozi Eze',
            'company' => 'Nisa Premier',
            'job_title' => 'Medical Consultant',
            'cadence_enabled' => true,
            'cadence_mode' => 'circle_default',
            'next_checkin_date' => '2026-12-10',
            'next_checkin_time' => '11:30',
        ]);
        $contact->circles()->sync([$circle->id]);
        ContactPhone::query()->create(['contact_id' => $contact->id, 'type' => 'Mobile', 'number' => '+2348027741908', 'is_primary' => true]);
        ContactEmail::query()->create(['contact_id' => $contact->id, 'type' => 'Personal', 'address' => 'ngozi@example.com', 'is_primary' => true]);

        $contact->load(['circles', 'phones', 'emails', 'addresses']);
        $queueItem = app(ReconnectQueueService::class)->formatQueueItem($contact, Carbon::today());
        $checkinStart = $contact->effectiveNextCheckinAt();
        $this->assertNotNull($checkinStart);

        $icsService = app(CheckinIcsService::class);
        $ics = $icsService->buildInvite($contact, $checkinStart, 'owner@ppn.local', 'Sylvester Eredire');
        $filename = $icsService->buildFilename($contact, $checkinStart);

        $unfolded = str_replace("\r\n ", '', $ics);
        $this->assertStringContainsString('BEGIN:VCALENDAR', $unfolded);
        $this->assertStringContainsString('METHOD:REQUEST', $unfolded);
        $this->assertStringContainsString('DTSTART:20261210T113000Z', $unfolded);
        $this->assertStringContainsString('DTEND:20261210T120000Z', $unfolded);
        $this->assertStringContainsString('SUMMARY:Check-In: Ngozi Eze', $unfolded);
        $this->assertStringContainsString('TRIGGER:-PT1H', $unfolded);
        $this->assertStringContainsString('TRIGGER:-PT15M', $unfolded);

        Mail::mailer('array')->to('owner@ppn.local', 'Sylvester Eredire')->send(new WeeklyCheckinDigestMail(
            ownerName: 'Sylvester Eredire',
            weekRangeLabel: 'Dec 7 – Dec 14, 2026',
            overdueItems: [],
            upcomingItems: [$queueItem],
            totalCount: 1,
        ));

        Mail::mailer('array')->to('owner@ppn.local', 'Sylvester Eredire')->send(new CheckinReminderMail(
            contact: $contact,
            queueItem: $queueItem,
            kind: '1_hour',
            checkinStart: $checkinStart,
            ownerName: 'Sylvester Eredire',
            ownerEmail: 'owner@ppn.local',
            icsContent: $ics,
            icsFilename: $filename,
        ));

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);

        /** @var SentMessage $digestSent */
        $digestSent = $messages[0];
        /** @var Email $digestEmail */
        $digestEmail = $digestSent->getOriginalMessage();
        $this->assertStringContainsString('Weekly List', (string) $digestEmail->getSubject());
        $this->assertStringContainsString('Ngozi Eze', (string) $digestEmail->getHtmlBody());
        $this->assertStringContainsString('Ngozi Eze', (string) $digestEmail->getTextBody());

        /** @var SentMessage $individualSent */
        $individualSent = $messages[1];
        /** @var Email $individualEmail */
        $individualEmail = $individualSent->getOriginalMessage();
        $this->assertStringContainsString('In 1 hour: Check in with Ngozi Eze', (string) $individualEmail->getSubject());
        $this->assertStringContainsString('+2348027741908', (string) $individualEmail->getHtmlBody());

        $attachments = $individualEmail->getAttachments();
        $this->assertCount(1, $attachments);
        /** @var DataPart $part */
        $part = $attachments[0];
        $headersString = $part->getPreparedHeaders()->toString();
        $this->assertStringContainsString('text/calendar', strtolower($headersString));
        $this->assertStringContainsString('method=REQUEST', $headersString);
        $this->assertStringContainsString('BEGIN:VCALENDAR', $part->getBody());
    }
}

