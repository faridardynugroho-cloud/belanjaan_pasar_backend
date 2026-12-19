<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DriverOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $code,
        public readonly int $expiresInMinutes = 5,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->code} adalah kode verifikasi BelanjaanDriver",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.customer-otp',
            text: 'mail.customer-otp-text',
            with: [
                'minutes' => $this->expiresInMinutes,
            ],
        );
    }
}
