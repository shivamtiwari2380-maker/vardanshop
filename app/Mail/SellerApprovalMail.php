<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SellerApprovalMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $seller,
        public string $status = 'approved'
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->status === 'approved'
            ? 'Congratulations! Your VardanStore Seller Account is Approved'
            : 'VardanStore Seller Application Update';

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.seller-approval');
    }
}
