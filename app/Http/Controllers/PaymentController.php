<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PaymentController
extends Controller
{
    /**
     * Create a local Order, create a Razorpay Order on the backend,
     * store a pending Payment record, and return public Checkout options.
     */
    public function createOrder(Request $request, Product $product): JsonResponse
    {
        if ($product->status !== 'approved') {
            return response()->json(['message' => 'Listing not available.'], 404);
        }

        if (!$product->is_available || $product->availability_status === 'out_of_stock') {
            return response()->json(['message' => 'This product is currently out of stock.'], 422);
        }

        $maxQty = $product->stock_quantity && $product->stock_quantity > 0 ? $product->stock_quantity : 100000;

        $data = $request->validate([
            'buyer_name' => ['required', 'string', 'max:150'],
            'buyer_phone' => ['required', 'string', 'min:8', 'max:25'],
            'buyer_email' => ['nullable', 'email', 'max:150'],
            'house_no' => ['required', 'string', 'max:150'],
            'road_area' => ['required', 'string', 'max:200'],
            'pincode' => ['required', 'string', 'min:4', 'max:15'],
            'subdistrict' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'address_type' => ['nullable', 'in:home,work,office'],
            'selected_size' => ['nullable', 'string', 'max:20'],
            'quantity' => ['required', 'integer', 'min:1', "max:{$maxQty}"],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $fullAddress = trim("{$data['house_no']}, {$data['road_area']}, {$data['subdistrict']}, {$data['district']} - {$data['pincode']}");

        $razorpayKey = $this->razorpayKey();
        $razorpaySecret = $this->razorpaySecret();

        if ($razorpayKey === '' || $razorpaySecret === '') {
            return response()->json([
                'message' => 'Razorpay Test API keys are not configured. Set RAZORPAY_KEY and RAZORPAY_SECRET in .env.',
            ], 500);
        }

        $user = $request->user();

        $result = DB::transaction(function () use ($user, $product, $data, $fullAddress, $razorpayKey, $razorpaySecret) {
            $lockedProduct = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

            if (!$lockedProduct->inStock() || ($lockedProduct->stock_quantity !== null && $lockedProduct->stock_quantity < $data['quantity'])) {
                return ['error' => 'Requested quantity is not available in stock.', 'status' => 422];
            }

            $unitPrice = (float) ($lockedProduct->price ?? 0);
            $oldUnitPrice = (float) ($lockedProduct->old_price && $lockedProduct->old_price > $unitPrice ? $lockedProduct->old_price : $unitPrice);
            $totalAmount = round($unitPrice * $data['quantity'], 2);
            $discountAmount = round(($oldUnitPrice - $unitPrice) * $data['quantity'], 2);

            if ($totalAmount < 1) {
                return ['error' => 'Online Razorpay payment requires a payable amount of at least ₹1.00.', 'status' => 422];
            }

            $order = Order::create([
                'order_number' => 'ORD-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6)),
                'product_id' => $lockedProduct->id,
                'user_id' => $user->id,
                'buyer_name' => $data['buyer_name'],
                'buyer_phone' => $data['buyer_phone'],
                'buyer_email' => $data['buyer_email'] ?? $user->email,
                'shipping_address' => $fullAddress,
                'house_no' => $data['house_no'],
                'road_area' => $data['road_area'],
                'pincode' => $data['pincode'],
                'subdistrict' => $data['subdistrict'],
                'district' => $data['district'],
                'city' => $data['district'],
                'address_type' => $data['address_type'] ?? ($user?->address_type ?: 'home'),
                'selected_size' => $data['selected_size'] ?? null,
                'notes' => $data['notes'] ?? null,
                'quantity' => $data['quantity'],
                'unit_price' => $unitPrice,
                'total_amount' => $totalAmount,
                'discount_amount' => $discountAmount,
                'payment_method' => 'razorpay',
                'payment_status' => 'pending',
                'order_status' => 'pending',
            ]);

            $amountPaise = (int) round($totalAmount * 100);

            $rzpResponse = Http::withBasicAuth($razorpayKey, $razorpaySecret)
                ->timeout(15)
                ->post('https://api.razorpay.com/v1/orders', [
                    'amount' => $amountPaise,
                    'currency' => 'INR',
                    'receipt' => $order->order_number,
                    'payment_capture' => 1,
                    'notes' => [
                        'order_id' => (string) $order->id,
                        'order_number' => $order->order_number,
                        'user_id' => (string) $user->id,
                        'product_id' => (string) $lockedProduct->id,
                    ],
                ]);

            if (!$rzpResponse->successful() || !$rzpResponse->json('id')) {
                Log::error('Razorpay order creation failed', [
                    'status' => $rzpResponse->status(),
                    'body' => $rzpResponse->body(),
                ]);
                throw new \RuntimeException('Unable to initialize Razorpay order. Please check your Razorpay Test keys.');
            }

            $razorpayOrderId = (string) $rzpResponse->json('id');

            $payment = Payment::create([
                'user_id' => $user->id,
                'order_id' => $order->id,
                'razorpay_order_id' => $razorpayOrderId,
                'razorpay_payment_id' => null,
                'payment_method' => 'razorpay',
                'amount' => $totalAmount,
                'status' => 'pending',
            ]);

            return [
                'order' => $order,
                'payment' => $payment,
                'amount_paise' => $amountPaise,
                'razorpay_order_id' => $razorpayOrderId,
            ];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        /** @var Order $order */
        $order = $result['order'];
        /** @var Payment $payment */
        $payment = $result['payment'];

        return response()->json([
            'razorpay_key' => $razorpayKey,
            'razorpay_order_id' => $result['razorpay_order_id'],
            'amount' => $result['amount_paise'],
            'currency' => 'INR',
            'payment_id' => $payment->id,
            'order_number' => $order->order_number,
            'name' => SiteSetting::getValue('site_name', 'InfoBazaar'),
            'description' => Str::limit($product->title, 80) . ' (' . $order->order_number . ')',
            'prefill' => [
                'name' => $order->buyer_name,
                'email' => $order->buyer_email,
                'contact' => $order->buyer_phone,
            ],
        ]);
    }

    /**
     * Verify Razorpay HMAC signature on the backend and update Payment + Order status.
     */
    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'payment_id' => ['required', 'integer'],
            'razorpay_order_id' => ['required', 'string', 'max:120'],
            'razorpay_payment_id' => ['required', 'string', 'max:120'],
            'razorpay_signature' => ['required', 'string', 'max:255'],
        ]);

        $payment = Payment::whereKey($data['payment_id'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if ($payment->status === 'success') {
            return redirect()->route('payment.success', ['payment_id' => $payment->id]);
        }

        if (!$payment->razorpay_order_id || !hash_equals($payment->razorpay_order_id, $data['razorpay_order_id'])) {
            abort(403, 'Razorpay order mismatch.');
        }

        $razorpayKey = $this->razorpayKey();
        $razorpaySecret = $this->razorpaySecret();

        $expectedSignature = hash_hmac(
            'sha256',
            $data['razorpay_order_id'] . '|' . $data['razorpay_payment_id'],
            $razorpaySecret
        );

        if (!hash_equals($expectedSignature, $data['razorpay_signature'])) {
            DB::transaction(function () use ($payment) {
                $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'success') {
                    $locked->update(['status' => 'failed']);
                    $locked->order?->update(['payment_status' => 'failed']);
                }
            });

            return redirect()
                ->route('payment.failed', ['payment_id' => $payment->id])
                ->with('error', 'Payment signature verification failed.');
        }

        // Fetch verified payment metadata from Razorpay API (method + capture state)
        $verifiedMethod = $payment->payment_method ?: 'razorpay';
        $finalStatus = 'success';

        try {
            $rzpPaymentRes = Http::withBasicAuth($razorpayKey, $razorpaySecret)
                ->timeout(10)
                ->get('https://api.razorpay.com/v1/payments/' . urlencode($data['razorpay_payment_id']));

            if ($rzpPaymentRes->successful()) {
                $rzpData = $rzpPaymentRes->json();
                if (!empty($rzpData['method'])) {
                    $verifiedMethod = (string) $rzpData['method'];
                }
                if (($rzpData['order_id'] ?? null) && $rzpData['order_id'] !== $payment->razorpay_order_id) {
                    abort(403, 'Payment does not belong to this order.');
                }
                $rzpStatus = $rzpData['status'] ?? 'captured';
                if ($rzpStatus === 'failed') {
                    $finalStatus = 'failed';
                } elseif (in_array($rzpStatus, ['created', 'authorized'], true)) {
                    $finalStatus = 'pending';
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Razorpay payment detail fetch skipped after signature verification', [
                'payment_id' => $payment->id,
                'message' => $e->getMessage(),
            ]);
        }

        DB::transaction(function () use ($payment, $data, $verifiedMethod, $finalStatus) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'success') {
                return;
            }

            $locked->update([
                'razorpay_payment_id' => $data['razorpay_payment_id'],
                'payment_method' => $verifiedMethod,
                'status' => $finalStatus,
            ]);

            if ($locked->order) {
                $wasAlreadyPaid = $locked->order->payment_status === 'paid';
                $locked->order->update([
                    'payment_method' => $verifiedMethod,
                    'payment_status' => $finalStatus === 'success' ? 'paid' : ($finalStatus === 'failed' ? 'failed' : 'pending'),
                    'order_status' => $finalStatus === 'success' ? 'confirmed' : $locked->order->order_status,
                    'gateway_payment_id' => $data['razorpay_payment_id'],
                ]);

                if ($finalStatus === 'success' && !$wasAlreadyPaid) {
                    $locked->order->product?->decrementStock((int) $locked->order->quantity);
                    BuyController::notifySeller($locked->order, 'placed');
                }
            }
        });

        return match ($finalStatus) {
            'success' => redirect()->route('payment.success', ['payment_id' => $payment->id]),
            'failed' => redirect()->route('payment.failed', ['payment_id' => $payment->id]),
            default => redirect()->route('payment.pending', ['payment_id' => $payment->id]),
        };
    }

    /**
     * Handle user cancelling / dismissing Razorpay Checkout modal -> pending view.
     */
    public function markPending(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'payment_id' => ['required', 'integer'],
        ]);

        $payment = Payment::whereKey($data['payment_id'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if ($payment->status === 'success') {
            return redirect()->route('payment.success', ['payment_id' => $payment->id]);
        }

        if ($payment->status !== 'pending') {
            $payment->update(['status' => 'pending']);
        }

        return redirect()->route('payment.pending', ['payment_id' => $payment->id]);
    }

    /**
     * Handle Razorpay payment.failed checkout callback.
     */
    public function markFailed(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'payment_id' => ['required', 'integer'],
            'razorpay_payment_id' => ['nullable', 'string', 'max:120'],
        ]);

        $payment = Payment::whereKey($data['payment_id'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        DB::transaction(function () use ($payment, $data) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'success') {
                return;
            }
            $locked->update([
                'razorpay_payment_id' => $data['razorpay_payment_id'] ?? $locked->razorpay_payment_id,
                'status' => 'failed',
            ]);
            $locked->order?->update(['payment_status' => 'failed']);
        });

        return redirect()->route('payment.failed', ['payment_id' => $payment->id]);
    }

    /**
     * Razorpay Webhook Endpoint (HMAC X-Razorpay-Signature verified, CSRF-exempt).
     */
    public function webhook(Request $request): JsonResponse
    {
        $webhookSecret = (string) config('services.razorpay.webhook_secret', '');
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $rawPayload = $request->getContent();

        if ($webhookSecret === '' || $signature === '') {
            return response()->json(['message' => 'Unauthorized webhook'], 403);
        }

        $expectedSignature = hash_hmac('sha256', $rawPayload, $webhookSecret);
        if (!hash_equals($expectedSignature, $signature)) {
            Log::warning('Razorpay webhook signature mismatch');
            return response()->json(['message' => 'Invalid webhook signature'], 403);
        }

        $payload = json_decode($rawPayload, true);
        if (!is_array($payload)) {
            return response()->json(['message' => 'Invalid payload'], 400);
        }

        $event = (string) ($payload['event'] ?? '');
        $paymentEntity = $payload['payload']['payment']['entity'] ?? null;
        $orderEntity = $payload['payload']['order']['entity'] ?? null;

        $razorpayOrderId = $paymentEntity['order_id'] ?? $orderEntity['id'] ?? null;
        $razorpayPaymentId = $paymentEntity['id'] ?? null;
        $method = $paymentEntity['method'] ?? null;
        $amountPaise = $paymentEntity['amount'] ?? $orderEntity['amount_paid'] ?? null;

        if (!$razorpayOrderId) {
            return response()->json(['status' => 'ignored']);
        }

        $payment = Payment::where('razorpay_order_id', $razorpayOrderId)->first();
        if (!$payment) {
            return response()->json(['status' => 'not_found']);
        }

        DB::transaction(function () use ($payment, $event, $razorpayPaymentId, $method, $amountPaise) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (in_array($event, ['payment.captured', 'order.paid'], true)) {
                $expectedPaise = (int) round(((float) $locked->amount) * 100);
                if ($amountPaise !== null && (int) $amountPaise !== $expectedPaise) {
                    Log::error('Razorpay webhook amount mismatch', [
                        'payment_id' => $locked->id,
                        'expected' => $expectedPaise,
                        'received' => $amountPaise,
                    ]);
                    return;
                }

                $locked->update([
                    'razorpay_payment_id' => $razorpayPaymentId ?: $locked->razorpay_payment_id,
                    'payment_method' => $method ?: $locked->payment_method,
                    'status' => 'success',
                ]);

                if ($locked->order) {
                    $wasAlreadyPaid = $locked->order->payment_status === 'paid';
                    $locked->order->update([
                        'payment_method' => $method ?: $locked->order->payment_method,
                        'payment_status' => 'paid',
                        'order_status' => 'confirmed',
                        'gateway_payment_id' => $razorpayPaymentId ?: $locked->order->gateway_payment_id,
                    ]);
                    if (!$wasAlreadyPaid) {
                        $locked->order->product?->decrementStock((int) $locked->order->quantity);
                        BuyController::notifySeller($locked->order, 'placed');
                    }
                }
            } elseif ($event === 'payment.authorized' && $locked->status !== 'success') {
                $locked->update([
                    'razorpay_payment_id' => $razorpayPaymentId ?: $locked->razorpay_payment_id,
                    'payment_method' => $method ?: $locked->payment_method,
                    'status' => 'pending',
                ]);
            } elseif ($event === 'payment.failed' && $locked->status !== 'success') {
                $locked->update([
                    'razorpay_payment_id' => $razorpayPaymentId ?: $locked->razorpay_payment_id,
                    'payment_method' => $method ?: $locked->payment_method,
                    'status' => 'failed',
                ]);

                $locked->order?->update(['payment_status' => 'failed']);
            }
        });

        return response()->json(['status' => 'ok']);
    }

    // Payment Success
    public function success(Request $request): View|RedirectResponse
    {
        $query = Payment::with('order.product')
            ->where('user_id', auth()->id())
            ->where('status', 'success');

        if ($request->filled('payment_id')) {
            $query->where('id', $request->integer('payment_id'));
        }

        $payment = $query->latest()->first();

        if (!$payment) {
            return redirect('/')
                ->with('error', 'Payment record not found.');
        }

        return view('payment.success', compact('payment'));
    }

    // Payment Pending
    public function pending(Request $request): View|RedirectResponse
    {
        $query = Payment::with('order.product')
            ->where('user_id', auth()->id())
            ->where('status', 'pending');

        if ($request->filled('payment_id')) {
            $query->where('id', $request->integer('payment_id'));
        }

        $payment = $query->latest()->first();

        if (!$payment) {
            return redirect('/')
                ->with('error', 'Payment record not found.');
        }

        return view('payment.pending', compact('payment'));
    }

    // Payment Failed
    public function failed(Request $request): View|RedirectResponse
    {
        $query = Payment::with('order.product')
            ->where('user_id', auth()->id())
            ->where('status', 'failed');

        if ($request->filled('payment_id')) {
            $query->where('id', $request->integer('payment_id'));
        }

        $payment = $query->latest()->first();

        if (!$payment) {
            return redirect('/')
                ->with('error', 'Payment record not found.');
        }

        return view('payment.failed', compact('payment'));
    }

    private function razorpayKey(): string
    {
        return (string) (config('services.razorpay.key') ?: SiteSetting::getValue('razorpay_key', ''));
    }

    private function razorpaySecret(): string
    {
        return (string) (config('services.razorpay.secret') ?: SiteSetting::getValue('razorpay_secret', ''));
    }
}
