<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class CustomerPasswordResetMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->code} adalah kode pemulihan kata sandi Belanjaan Pasar",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.customer-password-reset',
            text: 'mail.customer-password-reset-text',
        );
    }
}