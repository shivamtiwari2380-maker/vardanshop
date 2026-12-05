<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $userName,
        public string $otp,
        public string $purpose = 'register'
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->purpose === 'reset_password'
            ? 'VardanStore Password Reset OTP (Valid 3 Minutes)'
            : 'VardanStore Account Verification OTP (Valid 3 Minutes)';

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.otp');
    }
}
