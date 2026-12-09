<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WeeklyCheckinDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array<string, mixed>>  $overdueItems
     * @param  list<array<string, mixed>>  $upcomingItems
     */
    public function __construct(
        public readonly string $ownerName,
        public readonly string $weekRangeLabel,
        public readonly array $overdueItems,
        public readonly array $upcomingItems,
        public readonly int $totalCount,
    ) {
    }

    public function envelope(): Envelope
    {
        $appName = (string) config('app.name', 'PPN');
        $noun = $this->totalCount === 1 ? 'check-in' : 'check-ins';

        return new Envelope(
            subject: "[{$appName} Check-Ins] Weekly List ({$this->weekRangeLabel}) — {$this->totalCount} {$noun}",
        );
    }

    public function content(): Content
    {
        $appName = (string) config('app.name', 'PPN');
        $reconnectUrl = rtrim((string) config('app.url', 'http://localhost'), '/').'/reconnect';

        return new Content(
            view: 'emails.checkins.weekly-digest',
            text: 'emails.checkins.weekly-digest-text',
            with: [
                'appName' => $appName,
                'ownerName' => $this->ownerName,
                'weekRangeLabel' => $this->weekRangeLabel,
                'overdueItems' => $this->overdueItems,
                'upcomingItems' => $this->upcomingItems,
                'totalCount' => $this->totalCount,
                'reconnectUrl' => $reconnectUrl,
            ],
        );
    }
}

