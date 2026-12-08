<?php

namespace Tests\Feature\Api\V1;

use App\Mail\ReminderLeadTimeMail;
use App\Models\Circle;
use App\Models\Contact;
use App\Models\Reminder;
use App\Models\ReminderEmailLog;
use App\Services\OwnerProvisioner;
use App\Services\ReminderIcsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

class ReminderEmailDeliveryTest extends TestCase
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

    public function test_email_and_invite_endpoints_require_unlocked_authentication(): void
    {
        $token = $this->signInOwner();
        $contact = Contact::query()->create(['full_name' => 'Adaeze Okafor']);
        $reminder = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Follow up with Adaeze',
            'remind_date' => '2026-12-15',
            'channels' => ['in_app', 'email'],
            'lead_times' => ['day_of'],
            'status' => 'pending',
        ]);

        $this->postJson('/api/v1/reminders/'.$reminder->id.'/send-email')->assertStatus(401);
        $this->getJson('/api/v1/reminders/'.$reminder->id.'/invite.ics')->assertStatus(401);

        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        $this->withToken($token)->postJson('/api/v1/reminders/'.$reminder->id.'/send-email')->assertStatus(423);
        $this->withToken($token)->getJson('/api/v1/reminders/'.$reminder->id.'/invite.ics')->assertStatus(423);
    }

    public function test_email_channel_requires_at_least_one_lead_time_on_create_and_update(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();
        $contact = Contact::query()->create(['full_name' => 'Tunde Bakare']);

        $this->withToken($token)->postJson('/api/v1/reminders', [
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Send Q1 deck',
            'remind_date' => '2026-12-20',
            'channels' => ['in_app', 'email'],
            'lead_times' => [],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['lead_times']);

        $created = $this->withToken($token)->postJson('/api/v1/reminders', [
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Send Q1 deck',
            'remind_date' => '2026-12-20',
            'channels' => ['in_app'],
            'lead_times' => [],
        ])->assertStatus(201);

        $reminderId = $created->json('data.reminder.id');

        $this->withToken($token)->patchJson('/api/v1/reminders/'.$reminderId, [
            'channels' => ['in_app', 'email'],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['lead_times']);

        $this->withToken($token)->patchJson('/api/v1/reminders/'.$reminderId, [
            'channels' => ['in_app', 'email'],
            'lead_times' => ['7_days', 'day_of'],
        ])->assertOk()
            ->assertJsonPath('data.reminder.channels', ['in_app', 'email'])
            ->assertJsonPath('data.reminder.lead_times', ['7_days', 'day_of']);
    }

    public function test_command_sends_emails_on_matching_lead_times_deduplicates_retries_and_advances_recurring(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-12-08 09:00:00');
        $token = $this->signInOwner();

        $contact = Contact::query()->create([
            'full_name' => 'Chidi Nwosu',
            'company' => 'Foster Studio',
            'job_title' => 'Senior Architect',
        ]);

        $sevenDaysOut = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'Custom Milestone',
            'title' => 'London Architecture Gala',
            'remind_date' => '2026-12-15',
            'remind_time' => '18:30',
            'recurrence' => 'yearly',
            'lead_times' => ['7_days', '1_day', 'day_of'],
            'channels' => ['in_app', 'email'],
            'notes' => 'Bring portfolio prints.',
            'status' => 'pending',
        ]);

        $threeDaysOut = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Non-lead-time check',
            'remind_date' => '2026-12-11',
            'lead_times' => ['7_days', '1_day', 'day_of'],
            'channels' => ['in_app', 'email'],
            'status' => 'pending',
        ]);

        $noEmailChannel = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'In-app only today',
            'remind_date' => '2026-12-08',
            'lead_times' => ['day_of'],
            'channels' => ['in_app', 'ical'],
            'status' => 'pending',
        ]);

        $completedToday = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Already completed today',
            'remind_date' => '2026-12-08',
            'lead_times' => ['day_of'],
            'channels' => ['email'],
            'status' => 'completed',
            'completed_at' => now()->subHour(),
        ]);

        // Dry run should preview without sending or writing logs
        $this->artisan('reminders:send-emails', ['--dry-run' => true])
            ->assertExitCode(0);
        Mail::assertNothingSent();
        $this->assertDatabaseCount('reminder_email_logs', 0);

        // Actual run on 2026-12-08 sends 7_days lead time for $sevenDaysOut only
        $this->artisan('reminders:send-emails')
            ->assertExitCode(0);

        Mail::assertSentCount(1);
        Mail::assertSent(ReminderLeadTimeMail::class, function (ReminderLeadTimeMail $mail) use ($sevenDaysOut): bool {
            return $mail->hasTo('owner@ppn.local')
                && $mail->reminder->id === $sevenDaysOut->id
                && $mail->leadTime === '7_days'
                && str_contains($mail->icsContent, 'METHOD:REQUEST')
                && str_contains($mail->icsContent, 'London Architecture Gala');
        });

        $this->assertDatabaseHas('reminder_email_logs', [
            'reminder_id' => $sevenDaysOut->id,
            'occurrence_date' => '2026-12-15',
            'lead_time' => '7_days',
            'status' => 'sent',
        ]);

        // Re-running on same day skips already-sent reminder
        $this->artisan('reminders:send-emails')
            ->assertExitCode(0);
        Mail::assertSentCount(1);

        // Unified feed reflects sent_lead_times metadata
        $this->withToken($token)->getJson('/api/v1/reminders?view=upcoming')
            ->assertOk()
            ->assertJsonPath('data.items.2.reminder_id', $sevenDaysOut->id)
            ->assertJsonPath('data.items.2.email_delivery.enabled', true)
            ->assertJsonPath('data.items.2.email_delivery.sent_lead_times.0', '7_days');

        // Simulate a failed 1_day attempt on 2026-12-14 -> retry should succeed and flip to sent
        ReminderEmailLog::query()->create([
            'reminder_id' => $sevenDaysOut->id,
            'occurrence_date' => '2026-12-15',
            'lead_time' => '1_day',
            'recipient_email' => 'owner@ppn.local',
            'status' => ReminderEmailLog::STATUS_FAILED,
            'error_message' => 'SMTP timeout',
        ]);

        $this->artisan('reminders:send-emails', ['--date' => '2026-12-14'])
            ->assertExitCode(0);

        Mail::assertSentCount(2);
        $this->assertDatabaseHas('reminder_email_logs', [
            'reminder_id' => $sevenDaysOut->id,
            'occurrence_date' => '2026-12-15',
            'lead_time' => '1_day',
            'status' => 'sent',
            'error_message' => null,
        ]);

        // Day-of on 2026-12-15
        $this->artisan('reminders:send-emails', ['--date' => '2026-12-15'])
            ->assertExitCode(0);
        Mail::assertSentCount(3);
        $this->assertDatabaseHas('reminder_email_logs', [
            'reminder_id' => $sevenDaysOut->id,
            'occurrence_date' => '2026-12-15',
            'lead_time' => 'day_of',
            'status' => 'sent',
        ]);

        // Complete recurring reminder on 2026-12-15 -> advances to 2027-12-15 and sends fresh 7_days email on 2027-12-08
        Carbon::setTestNow('2026-12-15 10:00:00');
        $freshToken = $this->signInOwner();
        $this->withToken($freshToken)->postJson('/api/v1/reminders/'.$sevenDaysOut->id.'/complete')
            ->assertOk()
            ->assertJsonPath('data.next_date', '2027-12-15');

        $this->artisan('reminders:send-emails', ['--date' => '2027-12-08'])
            ->assertExitCode(0);

        Mail::assertSentCount(4);
        $this->assertDatabaseHas('reminder_email_logs', [
            'reminder_id' => $sevenDaysOut->id,
            'occurrence_date' => '2027-12-15',
            'lead_time' => '7_days',
            'status' => 'sent',
        ]);

        // Ensure ignored items never logged
        $this->assertDatabaseMissing('reminder_email_logs', ['reminder_id' => $threeDaysOut->id]);
        $this->assertDatabaseMissing('reminder_email_logs', ['reminder_id' => $noEmailChannel->id]);
        $this->assertDatabaseMissing('reminder_email_logs', ['reminder_id' => $completedToday->id]);
    }

    public function test_create_and_update_immediately_send_if_today_matches_lead_time_without_duplicating(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $contact = Contact::query()->create(['full_name' => 'Sarah Jenkins']);

        // Due today -> immediate email + .ics attachment
        $createdToday = $this->withToken($token)->postJson('/api/v1/reminders', [
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Call Sarah today',
            'remind_date' => '2026-12-08',
            'remind_time' => '15:00',
            'lead_times' => ['1_day', 'day_of'],
            'channels' => ['in_app', 'email'],
        ]);

        $createdToday->assertStatus(201)
            ->assertJsonPath('data.email_delivery.triggered', true)
            ->assertJsonPath('data.email_delivery.sent', true)
            ->assertJsonPath('data.email_delivery.lead_time', 'day_of');

        Mail::assertSentCount(1);

        // Scheduler run on same day must NOT duplicate
        $this->artisan('reminders:send-emails')->assertExitCode(0);
        Mail::assertSentCount(1);

        // 10 days out -> no immediate email
        $future = $this->withToken($token)->postJson('/api/v1/reminders', [
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Call Sarah later',
            'remind_date' => '2026-12-18',
            'lead_times' => ['7_days', '1_day', 'day_of'],
            'channels' => ['in_app', 'email'],
        ]);

        $future->assertStatus(201)
            ->assertJsonPath('data.email_delivery.triggered', false)
            ->assertJsonPath('data.email_delivery.sent', false);
        Mail::assertSentCount(1);

        // Updating future reminder to tomorrow (2026-12-09) triggers immediate 1_day email
        $futureId = $future->json('data.reminder.id');
        $this->withToken($token)->patchJson('/api/v1/reminders/'.$futureId, [
            'remind_date' => '2026-12-09',
        ])->assertOk()
            ->assertJsonPath('data.email_delivery.triggered', true)
            ->assertJsonPath('data.email_delivery.sent', true)
            ->assertJsonPath('data.email_delivery.lead_time', '1_day');

        Mail::assertSentCount(2);
    }

    public function test_manual_send_email_works_repeatedly_without_blocking_scheduled_lead_times(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-12-08 10:00:00');
        $token = $this->signInOwner();

        $contact = Contact::query()->create(['full_name' => 'Kemi Adeyemi']);

        $reminder = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'Custom Milestone',
            'title' => 'Q1 UX Review',
            'remind_date' => '2026-12-15',
            'lead_times' => ['7_days', '1_day', 'day_of'],
            'channels' => ['in_app', 'email'],
            'status' => 'pending',
        ]);

        // Manual send works twice in a row
        $this->withToken($token)->postJson('/api/v1/reminders/'.$reminder->id.'/send-email')
            ->assertOk()
            ->assertJsonPath('data.email_delivery.sent', true)
            ->assertJsonPath('data.email_delivery.lead_time', 'manual');

        $this->withToken($token)->postJson('/api/v1/reminders/'.$reminder->id.'/send-email')
            ->assertOk()
            ->assertJsonPath('data.email_delivery.sent', true);

        Mail::assertSentCount(2);

        // Scheduled 7_days lead time on 2026-12-08 still fires normally
        $this->artisan('reminders:send-emails')->assertExitCode(0);
        Mail::assertSentCount(3);

        // Completed reminders cannot trigger manual send
        $reminder->update(['status' => Reminder::STATUS_COMPLETED, 'completed_at' => now()]);
        $this->withToken($token)->postJson('/api/v1/reminders/'.$reminder->id.'/send-email')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'REMINDER_NOT_PENDING');
    }

    public function test_ics_invite_content_and_rendered_email_mime_attachment(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        config(['mail.default' => 'array']);
        $token = $this->signInOwner();

        $circle = Circle::query()->create([
            'name' => 'Work',
            'slug' => 'work',
            'cadence_days' => 30,
            'sort_order' => 1,
        ]);

        $contact = Contact::query()->create([
            'full_name' => 'David Mensah',
            'company' => 'Accra Ventures',
            'job_title' => 'Managing Partner',
        ]);
        $contact->circles()->sync([$circle->id]);

        $timedReminder = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Angel Syndicate Catch-up',
            'remind_date' => '2026-12-15',
            'remind_time' => '14:30',
            'recurrence' => 'quarterly',
            'lead_times' => ['7_days', '1_day', 'day_of'],
            'channels' => ['in_app', 'email'],
            'notes' => 'Review Q1 deal flow.',
            'status' => 'pending',
        ]);

        $allDayReminder = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'Birthday',
            'title' => 'Birthday Dinner',
            'remind_date' => '2026-12-20',
            'remind_time' => null,
            'recurrence' => 'yearly',
            'lead_times' => ['day_of'],
            'channels' => ['email'],
            'status' => 'pending',
        ]);

        // Download single-reminder invite endpoint (timed)
        $inviteResponse = $this->withToken($token)->get('/api/v1/reminders/'.$timedReminder->id.'/invite.ics');
        $inviteResponse->assertOk();
        $this->assertStringContainsString('text/calendar', strtolower((string) $inviteResponse->headers->get('Content-Type')));
        $this->assertStringContainsString('method=request', strtolower((string) $inviteResponse->headers->get('Content-Type')));

        $icsBody = $inviteResponse->getContent();
        $unfolded = str_replace("\r\n ", '', $icsBody);
        $this->assertStringContainsString('BEGIN:VCALENDAR', $unfolded);
        $this->assertStringContainsString('METHOD:REQUEST', $unfolded);
        $this->assertStringContainsString('BEGIN:VEVENT', $unfolded);
        $this->assertStringContainsString('UID:ppn-reminder-'.$timedReminder->id.'@', $unfolded);
        $this->assertStringContainsString('DTSTART:20261215T143000Z', $unfolded);
        $this->assertStringContainsString('DTEND:20261215T150000Z', $unfolded);
        $this->assertStringContainsString('ORGANIZER;CN=', $unfolded);
        $this->assertStringContainsString('ATTENDEE;CN="Sylvester Eredire"', $unfolded);
        $this->assertStringContainsString('mailto:owner@ppn.local', $unfolded);
        $this->assertStringContainsString('SUMMARY:David Mensah — Angel Syndicate Catch-up', $unfolded);
        $this->assertStringContainsString('RRULE:FREQ=MONTHLY;INTERVAL=3', $unfolded);
        $this->assertStringContainsString('TRIGGER:-P7D', $unfolded);
        $this->assertStringContainsString('TRIGGER:-P1D', $unfolded);
        $this->assertStringContainsString('TRIGGER:-PT15M', $unfolded);

        // Verify all-day invite formatting
        $allDayIcs = app(ReminderIcsService::class)->buildInvite($allDayReminder, 'owner@ppn.local', 'Sylvester Eredire');
        $allDayUnfolded = str_replace("\r\n ", '', $allDayIcs);
        $this->assertStringContainsString('DTSTART;VALUE=DATE:20261220', $allDayUnfolded);
        $this->assertStringContainsString('DTEND;VALUE=DATE:20261221', $allDayUnfolded);
        $this->assertStringContainsString('RRULE:FREQ=YEARLY', $allDayUnfolded);
        $this->assertStringContainsString('TRIGGER:PT0S', $allDayUnfolded);

        // Verify real rendered MIME via array mailer includes HTML body, text body, and .ics attachment
        Mail::mailer('array')->to('owner@ppn.local', 'Sylvester Eredire')->send(new ReminderLeadTimeMail(
            reminder: $timedReminder->load('contact.circles'),
            leadTime: '7_days',
            ownerName: 'Sylvester Eredire',
            ownerEmail: 'owner@ppn.local',
            icsContent: $icsBody,
            icsFilename: 'ppn-reminder-'.$timedReminder->id.'-angel-syndicate-catch-up.ics',
        ));

        $sentMessages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sentMessages);

        /** @var SentMessage $sent */
        $sent = $sentMessages->first();
        $symfonyEmail = $sent->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $symfonyEmail);
        $this->assertStringContainsString('Angel Syndicate Catch-up', (string) $symfonyEmail->getSubject());
        $this->assertStringContainsString('Review Q1 deal flow.', (string) $symfonyEmail->getHtmlBody());
        $this->assertStringContainsString('Angel Syndicate Catch-up', (string) $symfonyEmail->getTextBody());

        $attachments = $symfonyEmail->getAttachments();
        $this->assertCount(1, $attachments);

        /** @var DataPart $part */
        $part = $attachments[0];
        $headersString = $part->getPreparedHeaders()->toString();
        $this->assertStringContainsString('text/calendar', strtolower($headersString));
        $this->assertStringContainsString('method=REQUEST', $headersString);
        $this->assertStringContainsString('BEGIN:VCALENDAR', $part->getBody());
    }

    public function test_timed_lead_times_send_at_one_hour_and_fifteen_minutes_before_meeting_start(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-12-15 07:59:00');
        $this->signInOwner();

        $contact = Contact::query()->create(['full_name' => 'Adaeze Okafor']);

        $meeting = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Product Launch Sync',
            'remind_date' => '2026-12-15',
            'remind_time' => '14:30',
            'lead_times' => ['day_of', '1_hour', '15_mins'],
            'channels' => ['in_app', 'email'],
            'status' => 'pending',
        ]);

        // 07:59 -> before daily_digest_hour (8), nothing sent
        $this->artisan('reminders:send-emails')->assertExitCode(0);
        Mail::assertNothingSent();

        // 08:00 -> day_of morning digest sent once
        Carbon::setTestNow('2026-12-15 08:00:00');
        $this->artisan('reminders:send-emails')->assertExitCode(0);
        Mail::assertSentCount(1);
        Mail::assertSent(ReminderLeadTimeMail::class, fn (ReminderLeadTimeMail $mail): bool => $mail->reminder->id === $meeting->id
            && $mail->leadTime === 'day_of');

        // 13:29 -> too early for 1_hour (13:30)
        Carbon::setTestNow('2026-12-15 13:29:00');
        $this->artisan('reminders:send-emails')->assertExitCode(0);
        Mail::assertSentCount(1);

        // 13:30 -> 1_hour sent once
        Carbon::setTestNow('2026-12-15 13:30:00');
        $this->artisan('reminders:send-emails')->assertExitCode(0);
        Mail::assertSentCount(2);
        Mail::assertSent(ReminderLeadTimeMail::class, fn (ReminderLeadTimeMail $mail): bool => $mail->reminder->id === $meeting->id
            && $mail->leadTime === '1_hour'
            && str_contains($mail->envelope()->subject, 'Starting in 1 hour:'));

        // 13:31 -> skipped (no duplicate)
        Carbon::setTestNow('2026-12-15 13:31:00');
        $this->artisan('reminders:send-emails')->assertExitCode(0);
        Mail::assertSentCount(2);

        // 14:15 -> 15_mins sent once
        Carbon::setTestNow('2026-12-15 14:15:00');
        $this->artisan('reminders:send-emails')->assertExitCode(0);
        Mail::assertSentCount(3);
        Mail::assertSent(ReminderLeadTimeMail::class, fn (ReminderLeadTimeMail $mail): bool => $mail->reminder->id === $meeting->id
            && $mail->leadTime === '15_mins'
            && str_contains($mail->envelope()->subject, 'Starting in 15 minutes:'));

        // 14:31 (after meeting start) -> unsent late reminder is NOT sent
        $lateMeeting = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Already Started Call',
            'remind_date' => '2026-12-15',
            'remind_time' => '14:30',
            'lead_times' => ['day_of', '1_hour', '15_mins'],
            'channels' => ['email'],
            'status' => 'pending',
        ]);
        Carbon::setTestNow('2026-12-15 14:31:00');
        $this->artisan('reminders:send-emails')->assertExitCode(0);
        Mail::assertSentCount(3);
        $this->assertDatabaseMissing('reminder_email_logs', ['reminder_id' => $lateMeeting->id]);
    }

    public function test_timed_lead_times_handle_midnight_crossing_immediate_overlap_validation_ics_and_cli_now(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-12-15 14:20:00');
        $token = $this->signInOwner();

        $contact = Contact::query()->create(['full_name' => 'Tunde Bakare']);

        // Validation: only timed lead times without remind_time returns 422 on remind_time
        $this->withToken($token)->postJson('/api/v1/reminders', [
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Missing Time Meeting',
            'remind_date' => '2026-12-16',
            'remind_time' => null,
            'lead_times' => ['1_hour', '15_mins'],
            'channels' => ['email'],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['remind_time']);

        // Creating a meeting 10 minutes before start sends ONLY 15_mins immediately (not 1_hour or day_of)
        $created = $this->withToken($token)->postJson('/api/v1/reminders', [
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Urgent 10-Min Call',
            'remind_date' => '2026-12-15',
            'remind_time' => '14:30',
            'lead_times' => ['day_of', '1_hour', '15_mins'],
            'channels' => ['in_app', 'email'],
        ]);

        $created->assertStatus(201)
            ->assertJsonPath('data.email_delivery.triggered', true)
            ->assertJsonPath('data.email_delivery.sent', true)
            ->assertJsonPath('data.email_delivery.lead_time', '15_mins');

        Mail::assertSentCount(1);

        // Running scheduler at 14:21 must not send 1_hour or day_of redundantly
        Carbon::setTestNow('2026-12-15 14:21:00');
        $this->artisan('reminders:send-emails')->assertExitCode(0);
        Mail::assertSentCount(1);

        // Midnight-crossing meeting at 2026-12-16 00:10
        $midnightMeeting = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'One-Time Follow-Up',
            'title' => 'Late Night Global Call',
            'remind_date' => '2026-12-16',
            'remind_time' => '00:10',
            'lead_times' => ['1_hour', '15_mins'],
            'channels' => ['email'],
            'status' => 'pending',
        ]);

        // 2026-12-15 23:10 -> 1_hour logged with occurrence_date = 2026-12-16
        $this->artisan('reminders:send-emails', ['--now' => '2026-12-15 23:10'])
            ->assertExitCode(0);
        Mail::assertSentCount(2);
        $this->assertDatabaseHas('reminder_email_logs', [
            'reminder_id' => $midnightMeeting->id,
            'occurrence_date' => '2026-12-16',
            'lead_time' => '1_hour',
            'status' => 'sent',
        ]);

        // 2026-12-15 23:55 -> 15_mins logged with occurrence_date = 2026-12-16
        $this->artisan('reminders:send-emails', ['--now' => '2026-12-15 23:55'])
            ->assertExitCode(0);
        Mail::assertSentCount(3);
        $this->assertDatabaseHas('reminder_email_logs', [
            'reminder_id' => $midnightMeeting->id,
            'occurrence_date' => '2026-12-16',
            'lead_time' => '15_mins',
            'status' => 'sent',
        ]);

        // ICS VALARM blocks deduplicate -PT15M when both day_of and 15_mins are selected
        $allAlarmsReminder = Reminder::query()->create([
            'contact_id' => $contact->id,
            'type' => 'Custom Milestone',
            'title' => 'All Alarms Check',
            'remind_date' => '2026-12-20',
            'remind_time' => '10:00',
            'lead_times' => ['7_days', '1_day', 'day_of', '1_hour', '15_mins'],
            'channels' => ['email'],
            'status' => 'pending',
        ]);

        $ics = app(ReminderIcsService::class)->buildInvite($allAlarmsReminder, 'owner@ppn.local', 'Sylvester Eredire');
        $unfolded = str_replace("\r\n ", '', $ics);
        $this->assertSame(1, substr_count($unfolded, 'TRIGGER:-P7D'));
        $this->assertSame(1, substr_count($unfolded, 'TRIGGER:-P1D'));
        $this->assertSame(1, substr_count($unfolded, 'TRIGGER:-PT1H'));
        $this->assertSame(1, substr_count($unfolded, 'TRIGGER:-PT15M'));
    }
}
