<?php

namespace App\Console\Commands;

use App\Services\ReminderEmailService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendReminderEmailsCommand extends Command
{
    protected $signature = 'reminders:send-emails
        {--date= : Override target date (YYYY-MM-DD)}
        {--now= : Override current date/time (YYYY-MM-DD HH:MM)}
        {--dry-run : Preview due reminder emails without sending}';

    protected $description = 'Send due reminder emails with .ics calendar invite attachments for matching lead times.';

    public function handle(ReminderEmailService $emailService): int
    {
        $rawDate = $this->option('date');
        $rawNow = $this->option('now');
        $hasDate = $rawDate !== null && trim((string) $rawDate) !== '';
        $hasNow = $rawNow !== null && trim((string) $rawNow) !== '';

        if ($hasDate && $hasNow) {
            $this->error('Use either --date or --now, not both.');

            return self::FAILURE;
        }

        $targetNow = null;
        $ignoreDailyDigestHour = false;

        if ($hasNow) {
            $nowStr = trim((string) $rawNow);
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $nowStr) !== 1) {
                $this->error("Invalid --now value \"{$nowStr}\". Expected YYYY-MM-DD HH:MM format.");

                return self::FAILURE;
            }

            $timezone = (string) config('app.timezone', 'UTC');
            $parsed = Carbon::createFromFormat('Y-m-d H:i', $nowStr, $timezone);
            if ($parsed === false || $parsed->format('Y-m-d H:i') !== $nowStr) {
                $this->error("Invalid --now value \"{$nowStr}\". Expected a valid date/time in YYYY-MM-DD HH:MM format.");

                return self::FAILURE;
            }

            $targetNow = $parsed;
        } elseif ($hasDate) {
            $dateStr = trim((string) $rawDate);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr) !== 1) {
                $this->error("Invalid --date value \"{$dateStr}\". Expected YYYY-MM-DD format.");

                return self::FAILURE;
            }

            $timezone = (string) config('app.timezone', 'UTC');
            $parsed = Carbon::createFromFormat('Y-m-d', $dateStr, $timezone);
            if ($parsed === false || $parsed->format('Y-m-d') !== $dateStr) {
                $this->error("Invalid --date value \"{$dateStr}\". Expected a valid calendar date in YYYY-MM-DD format.");

                return self::FAILURE;
            }

            $targetNow = $parsed->startOfDay();
            $ignoreDailyDigestHour = true;
        }

        $dryRun = (bool) $this->option('dry-run');
        $summary = $emailService->sendDueEmails($targetNow, $dryRun, $ignoreDailyDigestHour);

        $modeLabel = $dryRun ? ' [DRY RUN]' : '';
        $this->info(sprintf(
            'Reminder emails (%s)%s — checked: %d, due: %d, sent: %d, skipped: %d, failed: %d',
            $summary['date'],
            $modeLabel,
            $summary['checked'],
            $summary['due'],
            $summary['sent'],
            $summary['skipped'],
            $summary['failed']
        ));

        foreach ($summary['items'] as $item) {
            $contact = $item['contact'] ?: 'Unknown';
            $line = sprintf(
                '  [%s] #%d (%s) %s — %s (%s)',
                strtoupper((string) $item['status']),
                $item['reminder_id'],
                $item['lead_time'],
                $contact,
                $item['title'],
                $item['occurrence_date']
            );

            if ($item['status'] === 'failed') {
                $this->warn($line.($item['error'] ? ' | '.$item['error'] : ''));
            } else {
                $this->line($line);
            }
        }

        if ($summary['owner_missing']) {
            $this->error('Owner email recipient is not configured. Run "php artisan ppn:set-owner" to configure the owner email.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
