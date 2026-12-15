<?php

namespace App\Http\Controllers;

use App\Mail\SellerOrderNotificationMail;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BuyController extends Controller
{
    public function show(Request $request, Product $product): View
    {
        if ($product->status !== 'approved') {
            abort(404);
        }

        $product->load(['category', 'subcategory', 'user']);
        $user = $request->user();
        $defaultQty = max(1, (int) $request->query('qty', 1));
        $availableSizes = is_array($product->sizes) ? array_values(array_filter($product->sizes)) : [];
        $requestedSize = $request->query('size') ? trim((string) $request->query('size')) : null;
        $selectedSize = $requestedSize && in_array($requestedSize, $availableSizes, true)
            ? $requestedSize
            : ($availableSizes[0] ?? $requestedSize);

        $availableColors = $product->availableColors();
        $requestedColor = $request->query('color') ? trim((string) $request->query('color')) : null;
        $selectedColor = $requestedColor && in_array($requestedColor, $availableColors, true)
            ? $requestedColor
            : ($availableColors[0] ?? $requestedColor);

        $seo = [
            'title' => "Checkout - {$product->title} | VardanShop",
            'description' => "Enter delivery address and complete order for {$product->title}.",
            'robots' => 'noindex,nofollow',
        ];

        return view('orders.buy', compact('product', 'user', 'defaultQty', 'selectedSize', 'selectedColor', 'seo'));
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        abort(403, 'Cash on Delivery is disabled. Please pay online via Razorpay.');
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();
        $isOwner = $order->user_id === $user->id;
        $isSeller = $order->product && $order->product->user_id === $user->id;

        if (!$user->isAdmin() && !$isOwner && !$isSeller) {
            abort(403, 'Unauthorized to cancel this order.');
        }

        if (in_array($order->order_status, ['delivered', 'completed', 'cancelled'], true)) {
            return back()->with('error', 'This order cannot be cancelled.');
        }

        if (!self::cancelOrderAtomically($order, 'Order cancelled')) {
            return back()->with('error', 'This order cannot be cancelled.');
        }

        return back()->with('success', "Order {$order->order_number} has been cancelled and seller has been notified.");
    }

    /**
     * Cancel a cancellable order atomically under row locks, restore stock if paid,
     * mark refund_initiated before external HTTP calls, and dispatch refund/notification.
     */
    public static function cancelOrderAtomically(Order $order, string $reason = 'Order cancelled'): bool
    {
        $refundOrderSnapshot = DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->first();
            if (!$lockedOrder || in_array($lockedOrder->order_status, ['delivered', 'completed', 'cancelled'], true)) {
                return false;
            }

            $wasPaidOnline = $lockedOrder->payment_method !== 'cod' && $lockedOrder->payment_status === 'paid';
            $updates = ['order_status' => 'cancelled'];
            if ($wasPaidOnline) {
                $updates['payment_status'] = 'refund_initiated';
            }
            $lockedOrder->update($updates);

            // Only restore product stock if stock was previously decremented (COD or verified paid order)
            $stockWasDeducted = $lockedOrder->payment_method === 'cod' || $wasPaidOnline;
            if ($stockWasDeducted && $lockedOrder->product_id) {
                $p = Product::whereKey($lockedOrder->product_id)->lockForUpdate()->first();
                if ($p && $p->stock_quantity !== null) {
                    $p->stock_quantity = $p->stock_quantity + $lockedOrder->quantity;
                    if ($p->stock_quantity > 0) {
                        $p->is_available = true;
                        $p->availability_status = 'available';
                    }
                    $p->save();
                }
            }

            return $wasPaidOnline ? $lockedOrder->fresh() : true;
        });

        if ($refundOrderSnapshot === false) {
            return false;
        }

        if ($refundOrderSnapshot instanceof Order) {
            try {
                self::processRefundForOrder($refundOrderSnapshot, $reason);
            } catch (\Throwable $e) {
                Log::critical('Refund processing failed after atomic order cancellation; awaiting reconciliation recovery', [
                    'order_id' => $refundOrderSnapshot->id,
                    'error' => get_class($e),
                ]);
            }
        }

        self::notifySeller($order->fresh('product.user'), 'cancelled');

        return true;
    }

    public function sellerOrderPreview(Request $request, Order $order): View
    {
        $user = $request->user();
        if (!$user->isAdmin() && $order->product?->user_id !== $user->id) {
            abort(403, 'Unauthorized access to seller order preview.');
        }

        $order->load(['product.category', 'product.subcategory', 'product.user', 'user', 'payments']);

        $seo = [
            'title' => "Seller Order Preview {$order->order_number} | VardanShop",
            'robots' => 'noindex,nofollow',
        ];

        return view('orders.seller-preview', compact('order', 'seo'));
    }

    public function updateOrderStatus(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (!$user->isAdmin() && $order->product?->user_id !== $user->id) {
            abort(403, 'Unauthorized to update this order status.');
        }

        return self::applyValidatedOrderStatusTransition(
            $request,
            $order,
            $user->isAdmin() ? 'Cancelled by admin' : 'Cancelled by seller'
        );
    }

    /**
     * Enforce shared payment, terminal-state, stock, and refund invariants on status transitions
     * across both admin and seller order status endpoints.
     */
    public static function applyValidatedOrderStatusTransition(
        Request $request,
        Order $order,
        string $cancelReason = 'Order cancelled'
    ): RedirectResponse|JsonResponse {
        $data = $request->validate([
            'order_status' => ['required', 'in:pending,confirmed,dispatched,delivered,completed,cancelled'],
            'payment_status' => ['nullable', 'in:pending,paid,failed,refund_initiated,refunded,refund_failed'],
        ]);

        $reject = function (string $field, string $message) use ($request): RedirectResponse|JsonResponse {
            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'errors' => [$field => [$message]]], 422);
            }
            return back()->withErrors([$field => $message])->with('error', $message);
        };

        $txResult = DB::transaction(function () use ($order, $data, $request) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($request->filled('payment_status') && $data['payment_status'] !== $lockedOrder->payment_status) {
                return [
                    'error' => ['payment_status', 'Payment status cannot be manually modified; it is controlled exclusively by Razorpay verification and refund workflows.'],
                ];
            }

            if ($lockedOrder->order_status === 'cancelled' && $data['order_status'] !== 'cancelled') {
                return [
                    'error' => ['order_status', 'Cancelled orders cannot be reopened or fulfilled.'],
                ];
            }

            if (in_array($lockedOrder->order_status, ['delivered', 'completed'], true) && $data['order_status'] !== $lockedOrder->order_status) {
                return [
                    'error' => ['order_status', 'Delivered or completed orders cannot be reverted or cancelled.'],
                ];
            }

            if (in_array($data['order_status'], ['confirmed', 'dispatched', 'delivered', 'completed'], true)
                && $lockedOrder->payment_status !== 'paid'
            ) {
                return [
                    'error' => ['order_status', 'Unpaid or unverified orders cannot be confirmed, dispatched, or delivered.'],
                ];
            }

            if ($data['order_status'] === 'cancelled' && $lockedOrder->order_status !== 'cancelled') {
                return ['delegate_cancel' => true];
            }

            $updates = ['order_status' => $data['order_status']];
            if (in_array($data['order_status'], ['delivered', 'completed'], true) && !$lockedOrder->delivered_at) {
                $updates['delivered_at'] = now();
            }

            $lockedOrder->update($updates);

            return ['ok' => true];
        });

        if (isset($txResult['error'])) {
            return $reject($txResult['error'][0], $txResult['error'][1]);
        }

        if (!empty($txResult['delegate_cancel'])) {
            self::cancelOrderAtomically($order, $cancelReason);
        }

        if ($request->expectsJson()) {
            return response()->json(['status' => 'ok', 'order_number' => $order->order_number]);
        }

        return back()->with('success', "Order {$order->order_number} status updated to {$order->fresh()->statusLabel()}.");
    }

    public function receipt(Request $request, Order $order): View
    {
        $user = $request->user();
        $ownsSession = $request->session()->get('recent_order_' . $order->order_number) === true;
        $ownsUser = $user && ($user->isAdmin() || $order->user_id === $user->id || $order->product?->user_id === $user->id);

        if (!$ownsSession && !$ownsUser) {
            abort(403, 'Unauthorized access to order receipt.');
        }

        $order->load(['product.category', 'product.subcategory', 'product.user', 'payments']);

        $seo = [
            'title' => ($order->isDelivered() ? "Tax Invoice {$order->order_number}" : "Track Order {$order->order_number}") . ' | VardanShop',
            'robots' => 'noindex,nofollow',
        ];

        return view('orders.receipt', compact('order', 'seo'));
    }

    public static function notifySeller(Order $order, string $eventType = 'placed'): void
    {
        $order->loadMissing('product.user');
        $sellerEmail = $order->product?->seller_email ?: $order->product?->user?->email;
        if (!$sellerEmail) {
            return;
        }

        try {
            Mail::to($sellerEmail)->send(new SellerOrderNotificationMail($order, $eventType));
        } catch (\Throwable $e) {
            Log::warning('Failed to send seller order email', [
                'order_id' => $order->id,
                'seller_email' => $sellerEmail,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function processRefundForOrder(Order $order, string $reason = 'Order cancelled'): void
    {
        // Phase 1: Atomically claim the per-order refund lock inside DB without holding locks over network I/O.
        $claim = DB::transaction(function () use ($order, $reason) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->first();
            if (!$lockedOrder) {
                return null;
            }

            $razorpayPaymentId = $lockedOrder->gateway_payment_id;
            if (!$razorpayPaymentId || !str_starts_with($razorpayPaymentId, 'pay_')) {
                return null;
            }

            $payment = Payment::where('razorpay_payment_id', $razorpayPaymentId)->first()
                ?? Payment::where('order_id', $lockedOrder->id)->whereIn('status', ['success', 'refunded'])->first();
            if (!$payment) {
                return null;
            }

            if (PaymentRefund::where('order_id', $lockedOrder->id)->where('status', 'processed')->exists()) {
                return null;
            }

            $lockKey = "order:{$lockedOrder->id}";
            $existing = PaymentRefund::where('order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->orderByDesc('id')
                ->first();
            $lockedByKey = PaymentRefund::where('active_lock_key', $lockKey)
                ->lockForUpdate()
                ->first();

            $active = $lockedByKey ?? $existing;
            $checkExistingRemote = false;

            if ($active) {
                if ($active->status === 'processed') {
                    return null;
                }
                if ($active->status === 'pending' && !empty($active->razorpay_refund_id)) {
                    return null;
                }
                if ($active->status === 'initiating' && $active->updated_at && $active->updated_at->gte(now()->subMinutes(2))) {
                    return null;
                }

                $canReclaim = $active->status === 'failed_transient'
                    || ($active->status === 'pending' && empty($active->razorpay_refund_id))
                    || ($active->status === 'initiating' && (!$active->updated_at || $active->updated_at->lt(now()->subMinutes(2))));

                if ($canReclaim) {
                    $active->update([
                        'active_lock_key' => $lockKey,
                        'status' => 'initiating',
                        'reason' => $reason ?: $active->reason,
                    ]);
                    $checkExistingRemote = true;
                    $refundRow = $active;
                } else {
                    // Prior row was terminal 'failed' (with active_lock_key = null); create a new claim row cleanly.
                    $refundRow = self::createRefundClaimRow($payment, $lockedOrder, $lockKey, $razorpayPaymentId, $reason);
                    if (!$refundRow) {
                        return null;
                    }
                }
            } else {
                $refundRow = self::createRefundClaimRow($payment, $lockedOrder, $lockKey, $razorpayPaymentId, $reason);
                if (!$refundRow) {
                    return null;
                }
            }

            if ($lockedOrder->payment_status !== 'refunded') {
                $lockedOrder->update(['payment_status' => 'refund_initiated']);
            }

            $refundAmount = (float) $lockedOrder->total_amount;

            return [
                'refund_row_id' => $refundRow->id,
                'order_id' => $lockedOrder->id,
                'payment_id' => $payment->id,
                'order_number' => (string) $lockedOrder->order_number,
                'razorpay_payment_id' => $razorpayPaymentId,
                'payment_total_amount' => (float) $payment->amount,
                'refund_amount' => $refundAmount,
                'amount_paise' => (int) round($refundAmount * 100),
                'reason' => $reason,
                'check_existing' => $checkExistingRemote,
            ];
        });

        if (!$claim) {
            return;
        }

        // Phase 2: Perform Razorpay Refund lookup/creation outside DB locks
        $key = (string) config('services.razorpay.key', '');
        $secret = (string) config('services.razorpay.secret', '');
        $razorpayPaymentId = $claim['razorpay_payment_id'];
        $amountPaise = $claim['amount_paise'];

        $refundStatus = 'failed_transient';
        $razorpayRefundId = null;

        if ($amountPaise < 100) {
            $refundStatus = 'failed';
        } elseif ($key !== '' && $secret !== '') {
            $remoteLookupOk = true;

            // Recovering from an interrupted/transient attempt: check paginated Razorpay refunds first so we NEVER create a duplicate refund
            if ($claim['check_existing']) {
                $lookup = self::fetchPaymentRefundsPaginated($key, $secret, $razorpayPaymentId, (int) $claim['order_id']);
                if (!$lookup['ok']) {
                    $remoteLookupOk = false;
                } else {
                    $matched = self::findMatchingExistingRazorpayRefund(
                        $lookup['items'],
                        $claim['order_number'],
                        $amountPaise,
                        $claim['payment_total_amount']
                    );
                    if ($matched) {
                        $razorpayRefundId = (string) $matched['id'];
                        $refundStatus = match ((string) ($matched['status'] ?? 'pending')) {
                            'processed' => 'processed',
                            'failed' => 'failed',
                            default => 'pending',
                        };
                    }
                }
            }

            if ($razorpayRefundId === null && $remoteLookupOk) {
                try {
                    $res = Http::withBasicAuth($key, $secret)
                        ->timeout(15)
                        ->post('https://api.razorpay.com/v1/payments/' . urlencode($razorpayPaymentId) . '/refund', [
                            'amount' => $amountPaise,
                            'receipt' => Str::limit('RFND-' . $claim['order_number'], 40, ''),
                            'notes' => [
                                'order_number' => $claim['order_number'],
                                'order_id' => (string) $claim['order_id'],
                                'reason' => $claim['reason'],
                            ],
                        ]);

                    if ($res->successful() && $res->json('id')) {
                        $razorpayRefundId = (string) $res->json('id');
                        $apiRefundStatus = (string) ($res->json('status') ?? 'pending');
                        $refundStatus = match ($apiRefundStatus) {
                            'processed' => 'processed',
                            'failed' => 'failed',
                            default => 'pending',
                        };
                    } elseif ($res->status() >= 400 && $res->status() < 500) {
                        $refundStatus = 'failed';
                        Log::error('Razorpay refund initiation rejected (4xx)', [
                            'order_id' => $claim['order_id'],
                            'http_status' => $res->status(),
                        ]);
                    } else {
                        $refundStatus = 'failed_transient';
                        Log::error('Razorpay refund initiation transient error', [
                            'order_id' => $claim['order_id'],
                            'http_status' => $res->status(),
                        ]);
                    }
                } catch (\Throwable $e) {
                    $refundStatus = 'failed_transient';
                    Log::warning('Razorpay refund request exception', [
                        'order_id' => $claim['order_id'],
                        'error' => get_class($e),
                    ]);
                }
            }
        }

        // Phase 3: Finalize Payment -> Order -> PaymentRefund cleanly under deterministic locks
        DB::transaction(function () use ($claim, $refundStatus, $razorpayRefundId) {
            $lockedPayment = Payment::whereKey($claim['payment_id'])->lockForUpdate()->first();
            $lockedOrder = Order::whereKey($claim['order_id'])->lockForUpdate()->first();
            $refundRow = PaymentRefund::whereKey($claim['refund_row_id'])->lockForUpdate()->first();

            if ($refundRow) {
                if ($refundRow->status === 'processed' && $refundStatus !== 'processed') {
                    return;
                }

                $refundRow->update([
                    'razorpay_refund_id' => $razorpayRefundId ?: $refundRow->razorpay_refund_id,
                    'status' => $refundStatus,
                    'active_lock_key' => $refundStatus === 'failed' ? null : "order:{$claim['order_id']}",
                    'processed_at' => $refundStatus === 'processed' ? ($refundRow->processed_at ?? now()) : $refundRow->processed_at,
                ]);
            }

            if ($lockedOrder && $lockedOrder->payment_status !== 'refunded') {
                $lockedOrder->update([
                    'payment_status' => match ($refundStatus) {
                        'processed' => 'refunded',
                        'failed' => 'refund_failed',
                        default => 'refund_initiated',
                    },
                ]);
            }

            if ($refundStatus === 'processed' && $lockedPayment) {
                PaymentController::syncParentPaymentRefundState($lockedPayment, $lockedOrder);
            }
        });
    }

    private static function createRefundClaimRow(
        Payment $payment,
        Order $order,
        string $lockKey,
        string $razorpayPaymentId,
        string $reason
    ): ?PaymentRefund {
        try {
            return PaymentRefund::create([
                'payment_id' => $payment->id,
                'order_id' => $order->id,
                'active_lock_key' => $lockKey,
                'razorpay_refund_id' => null,
                'razorpay_payment_id' => $razorpayPaymentId,
                'amount' => (float) $order->total_amount,
                'status' => 'initiating',
                'reason' => $reason,
                'processed_at' => null,
            ]);
        } catch (QueryException) {
            return null;
        }
    }

    private static function fetchPaymentRefundsPaginated(
        string $key,
        string $secret,
        string $razorpayPaymentId,
        int $orderId
    ): array {
        $pageSize = 100;
        $maxPages = 5;
        $skip = 0;
        $allItems = [];

        for ($page = 0; $page < $maxPages; $page++) {
            try {
                $listRes = Http::withBasicAuth($key, $secret)
                    ->timeout(15)
                    ->get('https://api.razorpay.com/v1/payments/' . urlencode($razorpayPaymentId) . '/refunds', [
                        'count' => $pageSize,
                        'skip' => $skip,
                    ]);
            } catch (\Throwable $e) {
                Log::warning('Razorpay existing refunds lookup exception during retry', [
                    'order_id' => $orderId,
                    'skip' => $skip,
                    'error' => get_class($e),
                ]);
                return ['ok' => false, 'items' => []];
            }

            if (!$listRes->successful()) {
                Log::warning('Razorpay existing refunds lookup did not succeed during retry', [
                    'order_id' => $orderId,
                    'skip' => $skip,
                    'http_status' => $listRes->status(),
                ]);
                return ['ok' => false, 'items' => []];
            }

            $payload = $listRes->json();
            $items = is_array($payload) ? ($payload['items'] ?? null) : null;
            if (!is_array($items)) {
                return ['ok' => false, 'items' => []];
            }

            $fetchedCount = count($items);
            foreach ($items as $item) {
                if (is_array($item)) {
                    $allItems[] = $item;
                }
            }

            if (array_key_exists('count', $payload) && is_numeric($payload['count']) && (int) $payload['count'] > $fetchedCount) {
                return ['ok' => false, 'items' => []];
            }

            if (!empty($payload['has_more'])) {
                if ($page === $maxPages - 1) {
                    return ['ok' => false, 'items' => []];
                }
                $skip += max($fetchedCount, $pageSize);
                continue;
            }

            if ($fetchedCount < $pageSize) {
                return ['ok' => true, 'items' => $allItems];
            }

            if ($page === $maxPages - 1) {
                return ['ok' => false, 'items' => []];
            }

            $skip += $fetchedCount;
        }

        return ['ok' => false, 'items' => []];
    }

    private static function findMatchingExistingRazorpayRefund(
        mixed $items,
        string $orderNumber,
        int $amountPaise,
        float $paymentTotalAmount
    ): ?array {
        if (!is_array($items)) {
            return null;
        }

        foreach ($items as $item) {
            if (!is_array($item) || empty($item['id'])) {
                continue;
            }
            $noteOrderNumber = $item['notes']['order_number'] ?? null;
            if (is_string($noteOrderNumber)
                && $noteOrderNumber === $orderNumber
                && isset($item['amount'])
                && (int) $item['amount'] === $amountPaise
                && !PaymentRefund::where('razorpay_refund_id', (string) $item['id'])->exists()
            ) {
                return $item;
            }
        }

        // Fallback only when a single full-payment refund matches exact total amount and has no conflicting order_number
        if ((int) round($paymentTotalAmount * 100) === $amountPaise) {
            foreach ($items as $item) {
                if (!is_array($item) || empty($item['id'])) {
                    continue;
                }
                $noteOrderNumber = $item['notes']['order_number'] ?? null;
                if ($noteOrderNumber !== null && $noteOrderNumber !== $orderNumber) {
                    continue;
                }
                if (isset($item['amount'])
                    && (int) $item['amount'] === $amountPaise
                    && !PaymentRefund::where('razorpay_refund_id', (string) $item['id'])->exists()
                ) {
                    return $item;
                }
            }
        }

        return null;
    }
}
