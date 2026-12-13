<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordResetMail extends Mailable
{
    public function __construct(
        public string $name,
        public string $link,
        public int $minutes = 60,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Vopi: პაროლის აღდგენა');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.password-reset');
    }
}
