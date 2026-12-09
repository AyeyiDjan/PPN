<?php

namespace App\Console\Commands;

use App\Services\CheckinEmailService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendCheckinEmailsCommand extends Command
{
    protected $signature = 'checkins:send-emails
        {--date= : Override target date (YYYY-MM-DD)}
        {--now= : Override current date/time (YYYY-MM-DD HH:MM)}
        {--weekly : Force sending the weekly check-ins digest list}
        {--dry-run : Preview due check-in emails without sending}';

    protected $description = 'Send weekly check-in digest list (Mondays) and individual day-of, 1-hour, and 15-minute check-in reminders.';

    public function handle(CheckinEmailService $checkinEmailService): int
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
        $timezone = (string) config('app.timezone', 'UTC');

        if ($hasNow) {
            $nowStr = trim((string) $rawNow);
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $nowStr) !== 1) {
                $this->error("Invalid --now value \"{$nowStr}\". Expected YYYY-MM-DD HH:MM format.");

                return self::FAILURE;
            }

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

            $parsed = Carbon::createFromFormat('Y-m-d', $dateStr, $timezone);
            if ($parsed === false || $parsed->format('Y-m-d') !== $dateStr) {
                $this->error("Invalid --date value \"{$dateStr}\". Expected a valid calendar date in YYYY-MM-DD format.");

                return self::FAILURE;
            }

            $targetNow = $parsed->startOfDay();
            $ignoreDailyDigestHour = true;
        }

        $dryRun = (bool) $this->option('dry-run');
        $forceWeekly = (bool) $this->option('weekly');
        $result = $checkinEmailService->processScheduled($targetNow, $dryRun, $ignoreDailyDigestHour, $forceWeekly);

        $weekly = $result['weekly'];
        $individual = $result['individual'];
        $modeLabel = $dryRun ? ' [DRY RUN]' : '';

        $weeklyStatus = $weekly['sent']
            ? "sent ({$weekly['count']} contacts)"
            : ($weekly['would_send']
                ? "would send ({$weekly['count']} contacts)"
                : ($weekly['skipped']
                    ? 'skipped (already sent)'
                    : ($weekly['empty'] ? 'skipped (none due)' : ($weekly['error'] ? 'failed' : 'not due'))));

        $this->info("Weekly check-in digest ({$weekly['week_key']}){$modeLabel}: {$weeklyStatus}");
        if (! empty($weekly['error'])) {
            $this->warn('  Weekly digest error: '.$weekly['error']);
        }

        $this->info(sprintf(
            'Individual check-in emails (%s)%s — checked: %d, due: %d, sent: %d, skipped: %d, failed: %d',
            $individual['date'],
            $modeLabel,
            $individual['checked'],
            $individual['due'],
            $individual['sent'],
            $individual['skipped'],
            $individual['failed']
        ));

        foreach ($individual['items'] as $item) {
            $line = sprintf(
                '  [%s] Contact #%d (%s) %s (%s)',
                strtoupper((string) $item['status']),
                $item['contact_id'],
                $item['kind'],
                $item['contact'],
                $item['occurrence_date']
            );

            if ($item['status'] === 'failed') {
                $this->warn($line.($item['error'] ? ' | '.$item['error'] : ''));
            } else {
                $this->line($line);
            }
        }

        if ($result['owner_missing']) {
            $this->error('Owner email recipient is not configured. Run "php artisan ppn:set-owner" to configure the owner email.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

