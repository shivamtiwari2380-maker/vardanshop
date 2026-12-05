<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SellerOrderNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public string $eventType = 'placed' // 'placed' or 'cancelled'
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->eventType === 'cancelled'
            ? "Order Cancelled ({$this->order->order_number}) - VardanStore"
            : "New Order Received ({$this->order->order_number}) - VardanStore";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.seller-order');
    }
}
