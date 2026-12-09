<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class CustomerOtpMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->code} adalah kode verifikasi Belanjaan Pasar",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.customer-otp',
            text: 'mail.customer-otp-text',
        );
    }
}
