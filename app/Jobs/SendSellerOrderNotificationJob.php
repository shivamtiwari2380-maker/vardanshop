<?php

namespace App\Jobs;

use App\Http\Controllers\BuyController;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendSellerOrderNotificationJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $orderId,
        public string $eventType = 'placed'
    ) {}

    public function handle(): void
    {
        $order = Order::with('product.user')->find($this->orderId);
        if (!$order) {
            return;
        }

        BuyController::notifySeller($order, $this->eventType);
    }
}
