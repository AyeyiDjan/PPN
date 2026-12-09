<?php

namespace App\Mail;

use App\Models\Contact;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class CheckinReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $queueItem
     */
    public function __construct(
        public readonly Contact $contact,
        public readonly array $queueItem,
        public readonly string $kind,
        public readonly Carbon $checkinStart,
        public readonly string $ownerName,
        public readonly string $ownerEmail,
        public readonly string $icsContent,
        public readonly string $icsFilename,
    ) {
    }

    public function envelope(): Envelope
    {
        $appName = (string) config('app.name', 'PPN');
        $contactName = $this->contact->full_name;

        $subject = match ($this->kind) {
            'day_of' => "[{$appName} Check-In] Today: Check in with {$contactName}",
            '1_hour' => "[{$appName} Check-In] In 1 hour: Check in with {$contactName}",
            '15_mins' => "[{$appName} Check-In] In 15 minutes: Check in with {$contactName}",
            default => "[{$appName} Check-In] Check in with {$contactName}",
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $appName = (string) config('app.name', 'PPN');

        $heading = match ($this->kind) {
            'day_of' => 'Check-In Due Today',
            '1_hour' => 'Check-In in 1 Hour',
            '15_mins' => 'Check-In in 15 Minutes',
            default => 'Keep-in-Touch Check-In Reminder',
        };

        $badge = match ($this->kind) {
            'day_of' => 'Due Today',
            '1_hour' => 'In 1 Hour',
            '15_mins' => 'In 15 Minutes',
            default => 'Check-In',
        };

        $reconnectUrl = rtrim((string) config('app.url', 'http://localhost'), '/').'/reconnect';

        return new Content(
            view: 'emails.checkins.individual',
            text: 'emails.checkins.individual-text',
            with: [
                'appName' => $appName,
                'ownerName' => $this->ownerName,
                'contact' => $this->contact,
                'queueItem' => $this->queueItem,
                'kind' => $this->kind,
                'heading' => $heading,
                'badge' => $badge,
                'checkinDateLabel' => $this->checkinStart->format('l, M j, Y'),
                'checkinTimeLabel' => $this->checkinStart->format('g:i A'),
                'reconnectUrl' => $reconnectUrl,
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

