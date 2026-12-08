<?php

namespace App\Mail;

use App\Models\Reminder;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class ReminderLeadTimeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Reminder $reminder,
        public readonly string $leadTime,
        public readonly string $ownerName,
        public readonly string $ownerEmail,
        public readonly string $icsContent,
        public readonly string $icsFilename,
    ) {
    }

    public function envelope(): Envelope
    {
        $appName = (string) config('app.name', 'PPN');
        $contactName = trim((string) ($this->reminder->contact?->full_name ?? 'Contact'));
        $title = trim((string) $this->reminder->title);

        $subjectPrefix = match ($this->leadTime) {
            '7_days' => 'In 7 days: ',
            '1_day' => 'Tomorrow: ',
            'day_of' => 'Today: ',
            '1_hour' => 'Starting in 1 hour: ',
            '15_mins' => 'Starting in 15 minutes: ',
            default => '',
        };

        return new Envelope(
            subject: "[{$appName} Reminder] {$subjectPrefix}{$title} — {$contactName}",
        );
    }

    public function content(): Content
    {
        $appName = (string) config('app.name', 'PPN');
        $contact = $this->reminder->contact;

        $leadTimeHeading = match ($this->leadTime) {
            '7_days' => 'Upcoming Reminder in 7 Days',
            '1_day' => 'Reminder Due Tomorrow',
            'day_of' => 'Reminder Due Today',
            '1_hour' => 'Starting in 1 Hour',
            '15_mins' => 'Starting in 15 Minutes',
            default => 'Reminder Notification',
        };

        $leadTimeBadge = match ($this->leadTime) {
            '7_days' => '7 Days Prior',
            '1_day' => '1 Day Prior',
            'day_of' => 'Due Today',
            '1_hour' => '1 Hour Before',
            '15_mins' => '15 Minutes Before',
            default => 'Reminder',
        };

        $remindDateLabel = $this->reminder->remind_date
            ? $this->reminder->remind_date->format('l, M j, Y')
            : '';

        $remindTimeLabel = null;
        if (is_string($this->reminder->remind_time) && preg_match('/^\d{2}:\d{2}$/', trim($this->reminder->remind_time)) === 1) {
            $remindTimeLabel = Carbon::createFromFormat('H:i', trim($this->reminder->remind_time))->format('g:i A');
        }

        $recurrenceLabel = match ($this->reminder->recurrence) {
            'yearly' => 'Yearly',
            'monthly' => 'Monthly',
            'quarterly' => 'Quarterly',
            default => 'One-time',
        };

        $remindersUrl = rtrim((string) config('app.url', 'http://localhost'), '/').'/reminders';

        return new Content(
            view: 'emails.reminders.lead-time',
            text: 'emails.reminders.lead-time-text',
            with: [
                'appName' => $appName,
                'ownerName' => $this->ownerName,
                'reminder' => $this->reminder,
                'contact' => $contact,
                'leadTime' => $this->leadTime,
                'leadTimeHeading' => $leadTimeHeading,
                'leadTimeBadge' => $leadTimeBadge,
                'remindDateLabel' => $remindDateLabel,
                'remindTimeLabel' => $remindTimeLabel,
                'recurrenceLabel' => $recurrenceLabel,
                'remindersUrl' => $remindersUrl,
                'icsFilename' => $this->icsFilename,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->icsContent, $this->icsFilename)
                ->withMime('text/calendar; charset=UTF-8; method=REQUEST'),
        ];
    }
}
