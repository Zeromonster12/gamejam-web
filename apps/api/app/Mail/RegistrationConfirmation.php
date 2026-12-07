<?php

namespace App\Mail;

use App\Support\Legal;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RegistrationConfirmation extends Mailable
{
    public function __construct(
        public string $intro,
        public bool $isLeader,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Registrácia na '.config('gamejam.event_name'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.registration', with: [
            'event' => config('gamejam.event_name'),
            'privacy' => Legal::text('mail.privacy'),
            'footer' => Legal::text($this->isLeader ? 'mail.leaderFooter' : 'mail.memberFooter'),
        ]);
    }
}
