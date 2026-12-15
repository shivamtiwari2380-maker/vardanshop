<?php

namespace App\Jobs;

use App\Http\Controllers\BuyController;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class InitiateOversellRefundJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $orderId,
        public string $reason = 'Insufficient stock at capture'
    ) {}

    public function handle(): void
    {
        $order = Order::find($this->orderId);
        if (!$order) {
            return;
        }

        BuyController::processRefundForOrder($order, $this->reason);
    }
}
