<?php

namespace App\Http\Controllers;

use App\Jobs\InitiateOversellRefundJob;
use App\Jobs\SendSellerOrderNotificationJob;
use App\Models\CartItem;
use App\Models\InfoUnlock;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\WebhookEvent;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PaymentController
extends Controller
{
    public const RESERVATION_TTL_MINUTES = 10;
    public const ORDER_PAYMENTS_PAGE_SIZE = 100;
    public const ORDER_PAYMENTS_MAX_PAGES = 5;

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
            'selected_color' => ['nullable', 'string', 'max:60'],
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

        if ($this->hasExcessivePendingPayments($user->id)) {
            return response()->json([
                'message' => 'Too many unpaid payment attempts. Please complete or wait a few minutes before retrying.',
            ], 429);
        }

        if (!$product->inStock() || ($product->stock_quantity !== null && $product->stock_quantity < $data['quantity'])) {
            return response()->json(['message' => 'Requested quantity is not available in stock.'], 422);
        }
        if ($product->stock_quantity !== null) {
            $reservedQty = $this->activeReservedStock($product->id);
            if (($product->stock_quantity - $reservedQty) < (int) $data['quantity']) {
                return response()->json(['message' => "{$product->title} is currently reserved by an active checkout. Please complete your pending checkout or try again shortly."], 409);
            }
        }

        $unitPrice = (float) ($product->price ?? 0);
        $totalAmount = round($unitPrice * $data['quantity'], 2);
        if ($totalAmount < 1) {
            return response()->json(['message' => 'Online Razorpay payment requires a payable amount of at least ₹1.00.'], 422);
        }

        $amountPaise = (int) round($totalAmount * 100);
        $orderNumber = 'ORD-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));

        // Call Razorpay Order API outside DB transaction so no row locks are held over network I/O
        try {
            $rzpResponse = Http::withBasicAuth($razorpayKey, $razorpaySecret)
                ->timeout(15)
                ->post('https://api.razorpay.com/v1/orders', [
                    'amount' => $amountPaise,
                    'currency' => 'INR',
                    'receipt' => $orderNumber,
                    'payment_capture' => 1,
                    'notes' => [
                        'order_number' => $orderNumber,
                        'user_id' => (string) $user->id,
                        'product_id' => (string) $product->id,
                    ],
                ]);
        } catch (\Throwable $e) {
            Log::warning('Razorpay order creation API unreachable', [
                'order_number' => $orderNumber,
                'error' => get_class($e),
            ]);
            return response()->json(['message' => 'Unable to reach Razorpay gateway right now. Please retry.'], 502);
        }

        if (!$rzpResponse->successful() || !$rzpResponse->json('id')) {
            Log::error('Razorpay order creation failed', [
                'status' => $rzpResponse->status(),
                'error_code' => $rzpResponse->json('error.code'),
                'order_number' => $orderNumber,
            ]);
            return response()->json(['message' => 'Unable to initialize Razorpay order. Please retry.'], 502);
        }

        $razorpayOrderId = (string) $rzpResponse->json('id');

        try {
            $result = DB::transaction(function () use ($user, $product, $data, $fullAddress, $orderNumber, $razorpayOrderId, $amountPaise) {
                $lockedProduct = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

                if ($lockedProduct->status !== 'approved' || !$lockedProduct->inStock() || ($lockedProduct->stock_quantity !== null && $lockedProduct->stock_quantity < $data['quantity'])) {
                    throw new \DomainException('Requested quantity is not available in stock.', 422);
                }

                $this->ensureSufficientUnreservedStock($lockedProduct, (int) $data['quantity']);

                $unitPrice = (float) ($lockedProduct->price ?? 0);
                $oldUnitPrice = (float) ($lockedProduct->old_price && $lockedProduct->old_price > $unitPrice ? $lockedProduct->old_price : $unitPrice);
                $totalAmount = round($unitPrice * $data['quantity'], 2);
                $discountAmount = round(($oldUnitPrice - $unitPrice) * $data['quantity'], 2);

                if ((int) round($totalAmount * 100) !== $amountPaise || $totalAmount < 1) {
                    throw new \DomainException('Product price changed during checkout. Please retry.', 409);
                }

                $order = Order::create([
                    'order_number' => $orderNumber,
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
                    'selected_color' => $data['selected_color'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'quantity' => $data['quantity'],
                    'unit_price' => $unitPrice,
                    'total_amount' => $totalAmount,
                    'discount_amount' => $discountAmount,
                    'payment_method' => 'razorpay',
                    'payment_status' => 'pending',
                    'order_status' => 'pending',
                ]);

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
        } catch (\DomainException $e) {
            Log::warning('Orphan Razorpay order rolled back locally', [
                'razorpay_order_id' => $razorpayOrderId,
                'user_id' => $user->id,
                'reason' => $e->getMessage(),
            ]);
            return response()->json(['message' => $e->getMessage()], $e->getCode() ?: 422);
        } catch (\Throwable $e) {
            Log::error('Orphan Razorpay order failed due to local transaction error', [
                'razorpay_order_id' => $razorpayOrderId,
                'user_id' => $user->id,
                'error' => get_class($e),
            ]);
            return response()->json(['message' => 'Unable to complete checkout initialization. Please retry.'], 500);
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
     * Create Orders for ALL items in the user's cart together + ONE combined Razorpay Order.
     */
    public function createCartOrder(Request $request): JsonResponse
    {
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
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $razorpayKey = $this->razorpayKey();
        $razorpaySecret = $this->razorpaySecret();
        if ($razorpayKey === '' || $razorpaySecret === '') {
            return response()->json([
                'message' => 'Razorpay Test API keys are not configured. Set RAZORPAY_KEY and RAZORPAY_SECRET in .env.',
            ], 500);
        }

        $user = $request->user();

        if ($this->hasExcessivePendingPayments($user->id)) {
            return response()->json([
                'message' => 'Too many unpaid payment attempts. Please complete or wait a few minutes before retrying.',
            ], 429);
        }

        $fullAddress = trim("{$data['house_no']}, {$data['road_area']}, {$data['subdistrict']}, {$data['district']} - {$data['pincode']}");
        $addrType = $data['address_type'] ?? ($user->address_type ?: 'home');
        $cartNotes = trim(($data['notes'] ?? '') . ' [CART_CHECKOUT]');

        // Snapshot cart and calculate expected amount before calling external Razorpay API
        $snapshotItems = CartItem::where('user_id', $user->id)->with('product')->get();
        if ($snapshotItems->isEmpty()) {
            return response()->json(['message' => 'Your shopping cart is empty.'], 422);
        }

        $snapshotTotal = 0;
        $snapshotQtyPerProduct = [];
        foreach ($snapshotItems as $item) {
            $p = $item->product;
            if (!$p || $p->status !== 'approved' || !$p->inStock()) {
                return response()->json(['message' => ($p?->title ?? 'Product') . ' is currently out of stock.'], 422);
            }
            $snapshotQtyPerProduct[$p->id] = ($snapshotQtyPerProduct[$p->id] ?? 0) + (int) $item->quantity;
            if ($p->stock_quantity !== null && $p->stock_quantity < $snapshotQtyPerProduct[$p->id]) {
                return response()->json(['message' => "Requested quantity for {$p->title} exceeds stock."], 422);
            }
            if ($p->stock_quantity !== null) {
                $reservedQty = $this->activeReservedStock($p->id);
                if (($p->stock_quantity - $reservedQty) < $snapshotQtyPerProduct[$p->id]) {
                    return response()->json(['message' => "{$p->title} is currently reserved by an active checkout. Please complete your pending checkout or try again shortly."], 409);
                }
            }
            $snapshotTotal += round(((float) ($p->price ?? 0)) * $item->quantity, 2);
        }

        $snapshotTotal = round($snapshotTotal, 2);
        if ($snapshotTotal < 1) {
            return response()->json(['message' => 'Online Razorpay payment requires a payable amount of at least ₹1.00.'], 422);
        }

        $amountPaise = (int) round($snapshotTotal * 100);
        $batchReceipt = 'CART-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));

        try {
            $rzpResponse = Http::withBasicAuth($razorpayKey, $razorpaySecret)
                ->timeout(15)
                ->post('https://api.razorpay.com/v1/orders', [
                    'amount' => $amountPaise,
                    'currency' => 'INR',
                    'receipt' => $batchReceipt,
                    'payment_capture' => 1,
                    'notes' => [
                        'order_count' => (string) $snapshotItems->count(),
                        'user_id' => (string) $user->id,
                    ],
                ]);
        } catch (\Throwable $e) {
            Log::warning('Razorpay cart order creation API unreachable', [
                'receipt' => $batchReceipt,
                'error' => get_class($e),
            ]);
            return response()->json(['message' => 'Unable to reach Razorpay gateway right now. Please retry.'], 502);
        }

        if (!$rzpResponse->successful() || !$rzpResponse->json('id')) {
            Log::error('Razorpay cart order creation failed', [
                'status' => $rzpResponse->status(),
                'error_code' => $rzpResponse->json('error.code'),
                'receipt' => $batchReceipt,
            ]);
            return response()->json(['message' => 'Unable to initialize Razorpay order. Please retry.'], 502);
        }

        $razorpayOrderId = (string) $rzpResponse->json('id');

        try {
            $result = DB::transaction(function () use ($user, $data, $fullAddress, $addrType, $cartNotes, $razorpayOrderId, $amountPaise) {
                $cartItems = CartItem::where('user_id', $user->id)
                    ->orderBy('product_id')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->with('product')
                    ->get();
                if ($cartItems->isEmpty()) {
                    throw new \DomainException('Your shopping cart is empty.', 422);
                }

                $requestedPerProduct = [];
                foreach ($cartItems as $item) {
                    $pid = (int) $item->product_id;
                    $requestedPerProduct[$pid] = ($requestedPerProduct[$pid] ?? 0) + (int) $item->quantity;
                }

                $productIds = array_keys($requestedPerProduct);
                sort($productIds);

                // Lock ALL involved products in deterministic ascending ID order BEFORE creating any Order rows
                // so multi-variant items for the same product are checked cumulatively without self-blocking.
                $lockedProducts = Product::whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($productIds as $pid) {
                    $lockedProduct = $lockedProducts->get($pid);
                    if (!$lockedProduct || $lockedProduct->status !== 'approved' || !$lockedProduct->inStock()) {
                        throw new \DomainException(($lockedProduct?->title ?? 'Product') . ' is currently out of stock.', 422);
                    }
                    $totalProductQty = $requestedPerProduct[$pid];
                    if ($lockedProduct->stock_quantity !== null && $lockedProduct->stock_quantity < $totalProductQty) {
                        throw new \DomainException("Requested quantity for {$lockedProduct->title} exceeds stock.", 422);
                    }
                    $this->ensureSufficientUnreservedStock($lockedProduct, $totalProductQty);
                }

                $createdOrders = [];
                $combinedTotal = 0;

                foreach ($cartItems as $item) {
                    $lockedProduct = $lockedProducts->get((int) $item->product_id);
                    $unitPrice = (float) ($lockedProduct->price ?? 0);
                    $oldUnitPrice = (float) ($lockedProduct->old_price && $lockedProduct->old_price > $unitPrice ? $lockedProduct->old_price : $unitPrice);
                    $itemTotal = round($unitPrice * $item->quantity, 2);
                    $itemDiscount = round(($oldUnitPrice - $unitPrice) * $item->quantity, 2);
                    $combinedTotal += $itemTotal;

                    $createdOrders[] = Order::create([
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
                        'address_type' => $addrType,
                        'selected_size' => $item->selected_size,
                        'selected_color' => $item->selected_color,
                        'notes' => $cartNotes,
                        'quantity' => $item->quantity,
                        'unit_price' => $unitPrice,
                        'total_amount' => $itemTotal,
                        'discount_amount' => $itemDiscount,
                        'payment_method' => 'razorpay',
                        'payment_status' => 'pending',
                        'order_status' => 'pending',
                    ]);
                }

                $combinedTotal = round($combinedTotal, 2);
                if ((int) round($combinedTotal * 100) !== $amountPaise || $combinedTotal < 1) {
                    throw new \DomainException('Cart prices changed during checkout. Please retry.', 409);
                }

                $primaryOrder = $createdOrders[0];

                // Link every order in this cart checkout batch via gateway_payment_id until payment capture replaces it
                Order::whereIn('id', collect($createdOrders)->pluck('id'))->update([
                    'gateway_payment_id' => $razorpayOrderId,
                ]);

                $payment = Payment::create([
                    'user_id' => $user->id,
                    'order_id' => $primaryOrder->id,
                    'razorpay_order_id' => $razorpayOrderId,
                    'razorpay_payment_id' => null,
                    'payment_method' => 'razorpay',
                    'amount' => $combinedTotal,
                    'status' => 'pending',
                ]);

                return [
                    'order' => $primaryOrder,
                    'count' => count($createdOrders),
                    'payment' => $payment,
                    'amount_paise' => $amountPaise,
                    'razorpay_order_id' => $razorpayOrderId,
                ];
            });
        } catch (\DomainException $e) {
            Log::warning('Orphan Razorpay cart order rolled back locally', [
                'razorpay_order_id' => $razorpayOrderId,
                'user_id' => $user->id,
                'reason' => $e->getMessage(),
            ]);
            return response()->json(['message' => $e->getMessage()], $e->getCode() ?: 422);
        } catch (\Throwable $e) {
            Log::error('Orphan Razorpay cart order failed due to local transaction error', [
                'razorpay_order_id' => $razorpayOrderId,
                'user_id' => $user->id,
                'error' => get_class($e),
            ]);
            return response()->json(['message' => 'Unable to complete cart checkout initialization. Please retry.'], 500);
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
            'name' => SiteSetting::getValue('site_name', 'VardanShop'),
            'description' => "Cart Order ({$result['count']} items)",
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
            'razorpay_order_id' => ['required', 'string', 'max:120', 'regex:/^order_[A-Za-z0-9_]+$/'],
            'razorpay_payment_id' => ['required', 'string', 'max:120', 'regex:/^pay_[A-Za-z0-9_]+$/'],
            'razorpay_signature' => ['required', 'string', 'max:255'],
        ]);

        $payment = Payment::whereKey($data['payment_id'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if (in_array($payment->status, ['success', 'refunded'], true)) {
            return redirect()->route('payment.success', ['payment_id' => $payment->id]);
        }

        if (!$payment->razorpay_order_id || !hash_equals($payment->razorpay_order_id, $data['razorpay_order_id'])) {
            abort(403, 'Razorpay order mismatch.');
        }

        // Prevent replay of an already consumed Razorpay payment ID on another order
        $replayedPayment = Payment::where('razorpay_payment_id', $data['razorpay_payment_id'])
            ->where('id', '!=', $payment->id)
            ->exists();
        if ($replayedPayment) {
            abort(403, 'Duplicate Razorpay payment reference detected.');
        }

        $razorpayKey = $this->razorpayKey();
        $razorpaySecret = $this->razorpaySecret();
        if ($razorpayKey === '' || $razorpaySecret === '') {
            abort(500, 'Razorpay gateway credentials are not configured.');
        }

        $expectedSignature = hash_hmac(
            'sha256',
            $data['razorpay_order_id'] . '|' . $data['razorpay_payment_id'],
            $razorpaySecret
        );

        if (!hash_equals($expectedSignature, $data['razorpay_signature'])) {
            Log::warning('Razorpay verify signature mismatch', ['payment_id' => $payment->id]);

            $targetRoute = $payment->status === 'failed' ? 'payment.failed' : 'payment.pending';

            return redirect()
                ->route($targetRoute, ['payment_id' => $payment->id])
                ->with('error', 'Payment signature verification failed.');
        }

        // Fetch verified payment metadata from Razorpay API — NEVER mark paid without confirmed capture!
        $verifiedMethod = $payment->payment_method ?: 'razorpay';
        $finalStatus = 'pending';
        $expectedPaise = (int) round(((float) $payment->amount) * 100);

        $verification = $this->fetchAndVerifyRazorpayPayment(
            $data['razorpay_payment_id'],
            (string) $payment->razorpay_order_id,
            $expectedPaise
        );

        if ($verification['outcome'] === 'captured') {
            $verifiedMethod = $verification['method'] ?: $verifiedMethod;
            $finalStatus = 'success';
        } elseif ($verification['outcome'] === 'pending') {
            $verifiedMethod = $verification['method'] ?: $verifiedMethod;
            $finalStatus = 'pending';
        } elseif ($verification['outcome'] === 'failed') {
            $verifiedMethod = $verification['method'] ?: $verifiedMethod;
            $finalStatus = 'failed';
        } elseif ($verification['outcome'] === 'rejected') {
            if (in_array($verification['reason'] ?? '', ['amount_mismatch', 'currency_mismatch', 'api_rejected'], true)) {
                $this->markPaymentRecordFailed($payment);
            }
            abort(403, $verification['message'] ?? 'Payment could not be verified with Razorpay.');
        } else {
            // Keep pending on network/API failure — webhook or reconciliation command will settle once confirmed
            $finalStatus = 'pending';
        }

        DB::transaction(function () use ($payment, $data, $verifiedMethod, $finalStatus) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['success', 'refunded'], true)) {
                return;
            }

            if (Payment::where('razorpay_payment_id', $data['razorpay_payment_id'])->where('id', '!=', $locked->id)->exists()) {
                abort(403, 'Duplicate Razorpay payment reference detected.');
            }

            // Do not downgrade an already failed payment unless verified as captured success
            if ($locked->status === 'failed' && $finalStatus !== 'success') {
                return;
            }

            $locked->update([
                'razorpay_payment_id' => $data['razorpay_payment_id'],
                'payment_method' => $verifiedMethod,
                'status' => $finalStatus,
            ]);

            self::applyOutcomeToBatchOrders(
                $locked,
                $verifiedMethod,
                $data['razorpay_payment_id'],
                $finalStatus
            );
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

        if (in_array($payment->status, ['success', 'refunded'], true)) {
            return redirect()->route('payment.success', ['payment_id' => $payment->id]);
        }

        if ($payment->status === 'failed') {
            return redirect()->route('payment.failed', ['payment_id' => $payment->id]);
        }

        return redirect()->route('payment.pending', ['payment_id' => $payment->id]);
    }

    /**
     * Handle Razorpay payment.failed client callback safely.
     * Never trust browser failure callbacks as authoritative proof; keep payment pending
     * until Razorpay API verification or a signed webhook confirms final state.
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

        if (in_array($payment->status, ['success', 'refunded'], true)) {
            return redirect()->route('payment.success', ['payment_id' => $payment->id]);
        }

        if ($payment->status === 'failed') {
            return redirect()->route('payment.failed', ['payment_id' => $payment->id]);
        }

        return redirect()
            ->route('payment.pending', ['payment_id' => $payment->id])
            ->with('error', 'Payment was not completed. Waiting for Razorpay status confirmation.');
    }

    /**
     * Razorpay Webhook Endpoint (HMAC X-Razorpay-Signature verified, CSRF-exempt).
     */
    public function webhook(Request $request): JsonResponse
    {
        $webhookSecret = (string) config('services.razorpay.webhook_secret', '');
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $rawPayload = $request->getContent();

        if ($webhookSecret === '' || $signature === '' || str_contains($webhookSecret, 'xxx')) {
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
        $refundEntity = $payload['payload']['refund']['entity'] ?? null;

        $razorpayOrderId = (is_array($paymentEntity) ? ($paymentEntity['order_id'] ?? null) : null)
            ?? (is_array($orderEntity) ? ($orderEntity['id'] ?? null) : null);
        $razorpayPaymentId = (is_array($paymentEntity) ? ($paymentEntity['id'] ?? null) : null)
            ?? (is_array($refundEntity) ? ($refundEntity['payment_id'] ?? null) : null);
        $razorpayRefundId = is_array($refundEntity) ? ($refundEntity['id'] ?? null) : null;
        $method = is_array($paymentEntity) ? ($paymentEntity['method'] ?? null) : null;
        $amountPaise = is_array($paymentEntity) ? ($paymentEntity['amount'] ?? null) : null;
        $currency = is_array($paymentEntity) ? ($paymentEntity['currency'] ?? null) : null;
        $entityStatus = is_array($paymentEntity) ? ($paymentEntity['status'] ?? null) : null;

        if ($request->headers->has('X-Razorpay-Event-Id')) {
            $headerEventId = trim((string) $request->header('X-Razorpay-Event-Id', ''));
            if ($headerEventId === ''
                || strlen($headerEventId) > 128
                || preg_match('/^[A-Za-z0-9_.\-:]+$/', $headerEventId) !== 1
            ) {
                return response()->json(['message' => 'Invalid X-Razorpay-Event-Id header'], 400);
            }
            $eventId = $headerEventId;
        } else {
            $eventId = 'sha256_' . hash('sha256', $event . '|' . $rawPayload);
        }

        $existingEvent = WebhookEvent::where('event_id', $eventId)->first();
        if ($existingEvent && $existingEvent->status === 'processed') {
            return response()->json(['status' => 'duplicate_ignored']);
        }

        // Handle refund webhooks separately via matching refund_id + payment_id
        if (in_array($event, ['refund.processed', 'refund.created', 'refund.failed'], true)) {
            if (!is_string($razorpayRefundId)
                || preg_match('/^rfnd_[A-Za-z0-9_]+$/', $razorpayRefundId) !== 1
                || !is_string($razorpayPaymentId)
                || preg_match('/^pay_[A-Za-z0-9_]+$/', $razorpayPaymentId) !== 1
            ) {
                $this->recordWebhookRejected($eventId, $event, null, is_string($razorpayPaymentId) ? $razorpayPaymentId : null);
                return response()->json(['status' => 'invalid_refund_identifiers'], 422);
            }

            try {
                $refundOutcome = DB::transaction(function () use ($eventId, $event, $razorpayRefundId, $razorpayPaymentId) {
                    $claim = $this->claimWebhookEvent($eventId, $event, null, $razorpayPaymentId);
                    if ($claim['halt']) {
                        return ['status' => $claim['status'], 'http' => $claim['http']];
                    }
                    /** @var WebhookEvent $evt */
                    $evt = $claim['event'];

                    $refundRow = PaymentRefund::where('razorpay_refund_id', $razorpayRefundId)->lockForUpdate()->first();
                    if (!$refundRow) {
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => 'refund_not_found', 'http' => 422];
                    }

                    if (!hash_equals((string) $refundRow->razorpay_payment_id, $razorpayPaymentId)) {
                        Log::warning('Razorpay refund webhook payment_id mismatch', [
                            'refund_row_id' => $refundRow->id,
                        ]);
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => 'refund_payment_mismatch', 'http' => 422];
                    }

                    $refundStatus = $event === 'refund.failed' ? 'failed' : ($event === 'refund.processed' ? 'processed' : 'pending');
                    if (
                        ($refundRow->status === 'processed' && $refundStatus !== 'processed')
                        || ($refundRow->status === 'failed' && $refundStatus === 'pending')
                    ) {
                        $evt->update(['status' => 'processed', 'processed_at' => now()]);
                        return ['status' => 'ok', 'http' => 200];
                    }

                    $refundRow->update([
                        'status' => $refundStatus,
                        'active_lock_key' => $refundStatus === 'failed' ? null : ($refundRow->active_lock_key ?: "order:{$refundRow->order_id}"),
                        'processed_at' => $refundStatus === 'processed' ? now() : $refundRow->processed_at,
                    ]);

                    $lockedRefundPayment = $refundRow->payment_id
                        ? Payment::whereKey($refundRow->payment_id)->lockForUpdate()->first()
                        : null;
                    $lockedOrder = $refundRow->order_id
                        ? Order::whereKey($refundRow->order_id)->lockForUpdate()->first()
                        : null;

                    if ($refundStatus === 'processed') {
                        $lockedOrder?->update(['payment_status' => 'refunded']);
                        if ($lockedRefundPayment) {
                            self::syncParentPaymentRefundState($lockedRefundPayment, $lockedOrder);
                        }
                    } elseif ($refundStatus === 'failed') {
                        if ($lockedOrder && $lockedOrder->payment_status !== 'refunded') {
                            $lockedOrder->update(['payment_status' => 'refund_failed']);
                        }
                    }

                    $evt->update(['status' => 'processed', 'processed_at' => now()]);
                    return ['status' => 'ok', 'http' => 200];
                });
            } catch (\Throwable $e) {
                $this->recordWebhookTransientFailure($eventId, $event, null, $razorpayPaymentId);
                Log::error('Razorpay refund webhook transient error', ['error' => get_class($e)]);
                return response()->json(['status' => 'transient_error_retry'], 503);
            }

            return response()->json(['status' => $refundOutcome['status']], $refundOutcome['http']);
        }

        $paymentEntityOrderId = is_array($paymentEntity) ? ($paymentEntity['order_id'] ?? null) : null;
        $orderEntityId = is_array($orderEntity) ? ($orderEntity['id'] ?? null) : null;

        if (is_string($paymentEntityOrderId)
            && is_string($orderEntityId)
            && $paymentEntityOrderId !== ''
            && $orderEntityId !== ''
            && !hash_equals($paymentEntityOrderId, $orderEntityId)
        ) {
            $this->recordWebhookRejected($eventId, $event, $orderEntityId, is_string($razorpayPaymentId) ? $razorpayPaymentId : null);
            return response()->json(['status' => 'order_mismatch'], 422);
        }

        if (!$razorpayOrderId || !is_string($razorpayOrderId)) {
            return response()->json(['status' => 'ignored'], 422);
        }

        $payment = Payment::where('razorpay_order_id', $razorpayOrderId)->first();
        if (!$payment) {
            $unlock = InfoUnlock::where('gateway', 'razorpay')
                ->where('gateway_order_id', $razorpayOrderId)
                ->first();
            if ($unlock) {
                return $this->handleInfoUnlockWebhook(
                    $unlock,
                    $eventId,
                    $event,
                    $razorpayOrderId,
                    is_string($razorpayPaymentId) ? $razorpayPaymentId : null,
                    is_array($paymentEntity) ? $paymentEntity : null,
                    $orderEntity
                );
            }

            if (in_array($event, ['payment.captured', 'order.paid'], true)) {
                Log::critical('Razorpay webhook received for unknown or orphan order_id', [
                    'razorpay_order_id' => $razorpayOrderId,
                    'razorpay_payment_id' => is_string($razorpayPaymentId) ? $razorpayPaymentId : null,
                    'event' => $event,
                ]);
            }

            return response()->json(['status' => 'not_found']);
        }

        // For BOTH payment.captured and order.paid, verify individual captured payment via Razorpay API outside DB locks
        $verifiedCapture = null;
        if ($event === 'payment.captured') {
            $expectedPaise = (int) round(((float) $payment->amount) * 100);
            $entityError = $this->validateWebhookPaymentEntity(
                is_array($paymentEntity) ? $paymentEntity : null,
                is_string($razorpayPaymentId) ? $razorpayPaymentId : null,
                (string) $payment->razorpay_order_id,
                $expectedPaise,
                'captured'
            );
            if ($entityError !== null) {
                if (in_array($entityError, ['amount_mismatch', 'currency_mismatch'], true)) {
                    Log::error('Razorpay webhook validation failed: ' . $entityError, ['payment_id' => $payment->id]);
                }
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, is_string($razorpayPaymentId) ? $razorpayPaymentId : null);
                return response()->json(['status' => $entityError], 422);
            }

            $apiCheck = $this->fetchAndVerifyRazorpayPayment(
                $razorpayPaymentId,
                (string) $payment->razorpay_order_id,
                $expectedPaise
            );

            if ($apiCheck['outcome'] === 'transient') {
                $this->recordWebhookTransientFailure($eventId, $event, $razorpayOrderId, $razorpayPaymentId);
                return response()->json(['status' => 'transient_error_retry'], 503);
            }

            if ($apiCheck['outcome'] !== 'captured') {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, $razorpayPaymentId);
                $reason = $apiCheck['reason'] ?? 'payment_not_captured';
                return response()->json(['status' => $reason], 422);
            }

            $verifiedCapture = $apiCheck['payment'];
            $method = $apiCheck['method'] ?: $method;
            $amountPaise = $verifiedCapture['amount'];
            $currency = $verifiedCapture['currency'];
            $entityStatus = $verifiedCapture['status'];
        } elseif ($event === 'payment.authorized') {
            if (is_array($orderEntity) && isset($orderEntity['id']) && (!is_string($orderEntity['id']) || !hash_equals((string) $payment->razorpay_order_id, $orderEntity['id']))) {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, is_string($razorpayPaymentId) ? $razorpayPaymentId : null);
                return response()->json(['status' => 'order_mismatch'], 422);
            }
            $expectedPaise = (int) round(((float) $payment->amount) * 100);
            $entityError = $this->validateWebhookPaymentEntity(
                is_array($paymentEntity) ? $paymentEntity : null,
                is_string($razorpayPaymentId) ? $razorpayPaymentId : null,
                (string) $payment->razorpay_order_id,
                $expectedPaise,
                'authorized'
            );
            if ($entityError !== null) {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, is_string($razorpayPaymentId) ? $razorpayPaymentId : null);
                return response()->json(['status' => $entityError], 422);
            }
        } elseif ($event === 'payment.failed') {
            if (is_array($orderEntity) && isset($orderEntity['id']) && (!is_string($orderEntity['id']) || !hash_equals((string) $payment->razorpay_order_id, $orderEntity['id']))) {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, is_string($razorpayPaymentId) ? $razorpayPaymentId : null);
                return response()->json(['status' => 'order_mismatch'], 422);
            }

            $expectedPaise = (int) round(((float) $payment->amount) * 100);
            $entityError = $this->validateWebhookPaymentEntity(
                is_array($paymentEntity) ? $paymentEntity : null,
                is_string($razorpayPaymentId) ? $razorpayPaymentId : null,
                (string) $payment->razorpay_order_id,
                $expectedPaise,
                'failed'
            );
            if ($entityError !== null) {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, is_string($razorpayPaymentId) ? $razorpayPaymentId : null);
                return response()->json(['status' => $entityError], 422);
            }
        } elseif ($event === 'order.paid') {
            $expectedPaise = (int) round(((float) $payment->amount) * 100);
            $orderPaymentsResult = self::inspectRazorpayOrderPayments($razorpayOrderId, $expectedPaise);

            if ($orderPaymentsResult['outcome'] === 'transient') {
                $this->recordWebhookTransientFailure($eventId, $event, $razorpayOrderId, null);
                return response()->json(['status' => $orderPaymentsResult['reason']], 503);
            }

            if ($orderPaymentsResult['outcome'] !== 'matched') {
                $reason = $orderPaymentsResult['reason'];
                Log::warning('Razorpay order.paid could not settle single captured payment', [
                    'payment_id' => $payment->id,
                    'matches' => $orderPaymentsResult['matches'] ?? 0,
                    'reason' => $reason,
                ]);
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, null);
                $body = ['status' => $reason];
                if (!empty($orderPaymentsResult['reconciliation_required'])) {
                    $body['reconciliation_required'] = true;
                }
                return response()->json($body, 422);
            }

            $verifiedCapture = $orderPaymentsResult['payment'];
            $razorpayPaymentId = (string) $verifiedCapture['id'];
            $method = !empty($verifiedCapture['method']) ? (string) $verifiedCapture['method'] : $method;
            $amountPaise = $verifiedCapture['amount'];
            $currency = $verifiedCapture['currency'];
            $entityStatus = $verifiedCapture['status'];
        }

        try {
            $outcome = DB::transaction(function () use (
                $payment,
                $eventId,
                $event,
                $razorpayOrderId,
                $razorpayPaymentId,
                $method,
                $amountPaise,
                $currency,
                $entityStatus,
                $paymentEntity,
                $verifiedCapture
            ) {
                $claim = $this->claimWebhookEvent($eventId, $event, $razorpayOrderId, is_string($razorpayPaymentId) ? $razorpayPaymentId : null);
                if ($claim['halt']) {
                    return ['status' => $claim['status'], 'http' => $claim['http']];
                }
                /** @var WebhookEvent $evt */
                $evt = $claim['event'];

                $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

                if (in_array($event, ['payment.captured', 'order.paid'], true)) {
                    $expectedPaise = (int) round(((float) $locked->amount) * 100);
                    $entityError = $this->validateWebhookPaymentEntity(
                        is_array($verifiedCapture) ? $verifiedCapture : null,
                        is_string($razorpayPaymentId) ? $razorpayPaymentId : null,
                        (string) $locked->razorpay_order_id,
                        $expectedPaise,
                        'captured'
                    );
                    if ($entityError !== null) {
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => $entityError, 'http' => 422];
                    }

                    if (Payment::where('razorpay_payment_id', $razorpayPaymentId)->where('id', '!=', $locked->id)->exists()) {
                        Log::error('Razorpay webhook duplicate payment_id rejected', ['payment_id' => $locked->id]);
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => 'duplicate_payment_id', 'http' => 422];
                    }

                    if (!in_array($locked->status, ['success', 'refunded'], true)) {
                        $locked->update([
                            'razorpay_payment_id' => $razorpayPaymentId,
                            'payment_method' => $method ?: $locked->payment_method,
                            'status' => 'success',
                        ]);

                        self::applyOutcomeToBatchOrders(
                            $locked,
                            $method ?: ($locked->payment_method ?: 'razorpay'),
                            $razorpayPaymentId,
                            'success'
                        );
                    }
                } elseif ($event === 'payment.authorized') {
                    $expectedPaise = (int) round(((float) $locked->amount) * 100);
                    $entityError = $this->validateWebhookPaymentEntity(
                        is_array($paymentEntity) ? $paymentEntity : null,
                        is_string($razorpayPaymentId) ? $razorpayPaymentId : null,
                        (string) $locked->razorpay_order_id,
                        $expectedPaise,
                        'authorized'
                    );
                    if ($entityError !== null) {
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => $entityError, 'http' => 422];
                    }

                    if (Payment::where('razorpay_payment_id', $razorpayPaymentId)->where('id', '!=', $locked->id)->exists()) {
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => 'duplicate_payment_id', 'http' => 422];
                    }

                    if (!in_array($locked->status, ['success', 'refunded', 'failed'], true)) {
                        $locked->update([
                            'razorpay_payment_id' => $razorpayPaymentId,
                            'payment_method' => $method ?: $locked->payment_method,
                            'status' => 'pending',
                        ]);
                    }
                } elseif ($event === 'payment.failed') {
                    $expectedPaise = (int) round(((float) $locked->amount) * 100);
                    $entityError = $this->validateWebhookPaymentEntity(
                        is_array($paymentEntity) ? $paymentEntity : null,
                        is_string($razorpayPaymentId) ? $razorpayPaymentId : null,
                        (string) $locked->razorpay_order_id,
                        $expectedPaise,
                        'failed'
                    );
                    if ($entityError !== null) {
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => $entityError, 'http' => 422];
                    }

                    if (Payment::where('razorpay_payment_id', $razorpayPaymentId)->where('id', '!=', $locked->id)->exists()) {
                        Log::error('Razorpay webhook payment.failed duplicate payment_id rejected', ['payment_id' => $locked->id]);
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => 'duplicate_payment_id', 'http' => 422];
                    }

                    // Never downgrade an already successful or refunded payment
                    if (!in_array($locked->status, ['success', 'refunded'], true)) {
                        $locked->update([
                            'razorpay_payment_id' => $razorpayPaymentId,
                            'payment_method' => $method ?: $locked->payment_method,
                            'status' => 'failed',
                        ]);

                        self::applyOutcomeToBatchOrders(
                            $locked,
                            $method ?: ($locked->payment_method ?: 'razorpay'),
                            $razorpayPaymentId,
                            'failed'
                        );
                    }
                } else {
                    $evt->update(['status' => 'ignored', 'processed_at' => now()]);
                    return ['status' => 'ignored', 'http' => 200];
                }

                $evt->update(['status' => 'processed', 'processed_at' => now()]);
                return ['status' => 'ok', 'http' => 200];
            });
        } catch (\Throwable $e) {
            $this->recordWebhookTransientFailure($eventId, $event, $razorpayOrderId, is_string($razorpayPaymentId) ? $razorpayPaymentId : null);
            Log::error('Razorpay webhook transient error', ['payment_id' => $payment->id, 'error' => get_class($e)]);
            return response()->json(['status' => 'transient_error_retry'], 503);
        }

        return response()->json(['status' => $outcome['status']], $outcome['http']);
    }

    // Payment Success
    public function success(Request $request): Response|RedirectResponse
    {
        $query = Payment::with('order.product')
            ->where('user_id', auth()->id())
            ->whereIn('status', ['success', 'refunded']);

        if ($request->filled('payment_id')) {
            $query->where('id', $request->integer('payment_id'));
        }

        $payment = $query->latest()->first();

        if (!$payment) {
            return redirect('/')
                ->with('error', 'Payment record not found.');
        }

        $orders = $this->resolveBatchOrders($payment, true);
        $refundedOrCancelledOrders = $orders->filter(fn (Order $o) =>
            in_array($o->payment_status, ['refund_initiated', 'refunded', 'refund_failed'], true)
            || $o->order_status === 'cancelled'
        );
        $fulfilledOrdersCount = $orders->count() - $refundedOrCancelledOrders->count();
        $isFullRefund = $orders->isNotEmpty() && $fulfilledOrdersCount === 0;
        $isPartialRefund = $refundedOrCancelledOrders->isNotEmpty() && $fulfilledOrdersCount > 0;

        return response()
            ->view('payment.success', compact('payment', 'orders', 'isFullRefund', 'isPartialRefund'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    // Payment Pending
    public function pending(Request $request): Response|RedirectResponse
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

        return response()
            ->view('payment.pending', compact('payment'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    // Payment Failed
    public function failed(Request $request): Response|RedirectResponse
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

        return response()
            ->view('payment.failed', compact('payment'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    private function hasExcessivePendingPayments(int $userId): bool
    {
        return Payment::where('user_id', $userId)
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subMinutes(10))
            ->count() >= 6;
    }

    public static function activeReservedStockForProduct(int $productId, array $excludeOrderIds = []): int
    {
        $query = Order::where('product_id', $productId)
            ->where('payment_method', 'razorpay')
            ->where('payment_status', 'pending')
            ->where('order_status', 'pending')
            ->where('created_at', '>=', now()->subMinutes(self::RESERVATION_TTL_MINUTES));

        if (!empty($excludeOrderIds)) {
            $query->whereNotIn('id', $excludeOrderIds);
        }

        return (int) $query->sum('quantity');
    }

    private function activeReservedStock(int $productId, int|array|null $excludeOrderIds = null): int
    {
        $excludeIds = match (true) {
            is_array($excludeOrderIds) => $excludeOrderIds,
            is_int($excludeOrderIds) => [$excludeOrderIds],
            default => [],
        };

        return self::activeReservedStockForProduct($productId, $excludeIds);
    }

    private function ensureSufficientUnreservedStock(Product $lockedProduct, int $requestedQty): void
    {
        if ($lockedProduct->stock_quantity === null) {
            return;
        }
        $reserved = $this->activeReservedStock($lockedProduct->id);
        if (($lockedProduct->stock_quantity - $reserved) < $requestedQty) {
            throw new \DomainException("{$lockedProduct->title} is currently reserved by an active checkout. Please complete your pending checkout or try again shortly.", 409);
        }
    }

    private function validateWebhookPaymentEntity(
        ?array $paymentEntity,
        ?string $razorpayPaymentId,
        string $expectedOrderId,
        int $expectedPaise,
        string $requiredStatus,
        string $expectedCurrency = 'INR'
    ): ?string {
        if (!is_array($paymentEntity)
            || !is_string($razorpayPaymentId)
            || preg_match('/^pay_[A-Za-z0-9_]+$/', $razorpayPaymentId) !== 1
        ) {
            return 'missing_payment_id';
        }

        $entityOrderId = $paymentEntity['order_id'] ?? null;
        if (!is_string($entityOrderId) || !hash_equals($expectedOrderId, $entityOrderId)) {
            return 'order_mismatch';
        }

        $entityStatus = $paymentEntity['status'] ?? null;
        if (!is_string($entityStatus) || $entityStatus !== $requiredStatus) {
            return match ($requiredStatus) {
                'captured' => 'payment_not_captured',
                'authorized' => 'payment_not_authorized',
                default => 'payment_not_failed',
            };
        }

        $amountPaise = $paymentEntity['amount'] ?? null;
        if (!isset($amountPaise) || !is_numeric($amountPaise) || (int) $amountPaise !== $expectedPaise) {
            return 'amount_mismatch';
        }

        $currency = $paymentEntity['currency'] ?? null;
        if (!is_string($currency) || strtoupper($currency) !== strtoupper($expectedCurrency)) {
            return 'currency_mismatch';
        }

        return null;
    }

    public static function inspectRazorpayOrderPayments(
        string $razorpayOrderId,
        int $expectedPaise,
        string $expectedCurrency = 'INR'
    ): array {
        $razorpayKey = (string) config('services.razorpay.key', '');
        $razorpaySecret = (string) config('services.razorpay.secret', '');
        if ($razorpayKey === '' || $razorpaySecret === '') {
            return ['outcome' => 'transient', 'reason' => 'transient_error_retry'];
        }

        $pageSize = self::ORDER_PAYMENTS_PAGE_SIZE;
        $maxPages = self::ORDER_PAYMENTS_MAX_PAGES;
        $skip = 0;
        $allItems = [];
        $incomplete = false;

        for ($page = 0; $page < $maxPages; $page++) {
            try {
                $apiRes = Http::withBasicAuth($razorpayKey, $razorpaySecret)
                    ->timeout(10)
                    ->get('https://api.razorpay.com/v1/orders/' . urlencode($razorpayOrderId) . '/payments', [
                        'count' => $pageSize,
                        'skip' => $skip,
                    ]);
            } catch (\Throwable $e) {
                Log::warning('Razorpay order.paid verification API unreachable', [
                    'razorpay_order_id' => $razorpayOrderId,
                    'skip' => $skip,
                ]);
                return ['outcome' => 'transient', 'reason' => 'reconciliation_required_retry'];
            }

            if ($apiRes->serverError()) {
                return ['outcome' => 'transient', 'reason' => 'reconciliation_required_retry'];
            }

            if (!$apiRes->successful()) {
                return ['outcome' => 'rejected', 'reason' => 'order_verification_failed'];
            }

            $payload = $apiRes->json();
            $items = is_array($payload) ? ($payload['items'] ?? null) : null;
            if (!is_array($items)) {
                $incomplete = true;
                break;
            }

            $fetchedCount = count($items);
            foreach ($items as $item) {
                if (is_array($item)) {
                    $allItems[] = $item;
                }
            }

            if (array_key_exists('count', $payload) && is_numeric($payload['count']) && (int) $payload['count'] > $fetchedCount) {
                $incomplete = true;
                break;
            }

            if (!empty($payload['has_more'])) {
                if ($page === $maxPages - 1) {
                    $incomplete = true;
                    break;
                }
                $skip += max($fetchedCount, $pageSize);
                continue;
            }

            if ($fetchedCount < $pageSize) {
                break;
            }

            if ($page === $maxPages - 1) {
                $incomplete = true;
                break;
            }

            $skip += $fetchedCount;
        }

        $dedupedItems = collect($allItems)
            ->unique(fn (array $item, int|string $idx) => !empty($item['id']) ? (string) $item['id'] : ('row_' . $idx))
            ->values();

        $capturedMatches = $dedupedItems
            ->filter(function (array $item) use ($razorpayOrderId, $expectedPaise, $expectedCurrency) {
                return !empty($item['id'])
                    && preg_match('/^pay_[A-Za-z0-9_]+$/', (string) $item['id']) === 1
                    && isset($item['order_id'])
                    && hash_equals($razorpayOrderId, (string) $item['order_id'])
                    && ($item['status'] ?? null) === 'captured'
                    && isset($item['amount'])
                    && is_numeric($item['amount'])
                    && (int) $item['amount'] === $expectedPaise
                    && strtoupper((string) ($item['currency'] ?? '')) === strtoupper($expectedCurrency);
            })
            ->values();

        if ($capturedMatches->count() > 1) {
            return [
                'outcome' => 'rejected',
                'reason' => 'ambiguous_payments_reconciliation_required',
                'reconciliation_required' => true,
                'matches' => $capturedMatches->count(),
                'empty_attempts' => false,
                'all_failed' => false,
            ];
        }

        if ($incomplete) {
            return [
                'outcome' => 'transient',
                'reason' => 'reconciliation_required_retry',
            ];
        }

        if ($capturedMatches->count() !== 1) {
            $emptyAttempts = $dedupedItems->isEmpty();
            $allFailed = !$emptyAttempts
                && $dedupedItems->every(fn (array $item) => ($item['status'] ?? null) === 'failed');

            return [
                'outcome' => 'rejected',
                'reason' => 'no_verified_captured_payment',
                'matches' => 0,
                'empty_attempts' => $emptyAttempts,
                'all_failed' => $allFailed,
            ];
        }

        return [
            'outcome' => 'matched',
            'payment' => $capturedMatches->first(),
        ];
    }

    public static function verifyRazorpayPaymentViaApi(
        string $razorpayPaymentId,
        string $expectedOrderId,
        int $expectedPaise,
        string $expectedCurrency = 'INR'
    ): array {
        $razorpayKey = (string) config('services.razorpay.key', '');
        $razorpaySecret = (string) config('services.razorpay.secret', '');
        if ($razorpayKey === '' || $razorpaySecret === '') {
            return ['outcome' => 'transient', 'reason' => 'missing_credentials'];
        }

        try {
            $res = Http::withBasicAuth($razorpayKey, $razorpaySecret)
                ->timeout(10)
                ->get('https://api.razorpay.com/v1/payments/' . urlencode($razorpayPaymentId));
        } catch (\Throwable $e) {
            Log::warning('Razorpay payment verification API unreachable', [
                'razorpay_order_id' => $expectedOrderId,
                'error' => get_class($e),
            ]);
            return ['outcome' => 'transient', 'reason' => 'network_error'];
        }

        if ($res->serverError()) {
            Log::warning('Razorpay payment verification returned 5xx', [
                'razorpay_order_id' => $expectedOrderId,
                'http_status' => $res->status(),
            ]);
            return ['outcome' => 'transient', 'reason' => 'upstream_5xx'];
        }

        if (!$res->successful()) {
            return ['outcome' => 'rejected', 'reason' => 'api_rejected', 'message' => 'Payment could not be verified with Razorpay.'];
        }

        $rzpData = $res->json();
        if (!is_array($rzpData) || ($rzpData['id'] ?? null) !== $razorpayPaymentId) {
            return ['outcome' => 'rejected', 'reason' => 'payment_id_mismatch', 'message' => 'Payment ID mismatch detected.'];
        }

        $method = !empty($rzpData['method']) ? (string) $rzpData['method'] : null;

        if (!isset($rzpData['order_id']) || !hash_equals($expectedOrderId, (string) $rzpData['order_id'])) {
            return ['outcome' => 'rejected', 'reason' => 'order_mismatch', 'message' => 'Payment does not belong to this order.'];
        }

        if (!isset($rzpData['amount']) || !is_numeric($rzpData['amount']) || (int) $rzpData['amount'] !== $expectedPaise) {
            return ['outcome' => 'rejected', 'reason' => 'amount_mismatch', 'message' => 'Payment amount mismatch detected.'];
        }

        if (strtoupper((string) ($rzpData['currency'] ?? '')) !== strtoupper($expectedCurrency)) {
            return ['outcome' => 'rejected', 'reason' => 'currency_mismatch', 'message' => 'Payment currency mismatch detected.'];
        }

        $rzpStatus = (string) ($rzpData['status'] ?? '');
        if ($rzpStatus === 'captured') {
            return ['outcome' => 'captured', 'method' => $method, 'payment' => $rzpData];
        }
        if ($rzpStatus === 'failed') {
            return ['outcome' => 'failed', 'method' => $method];
        }

        return ['outcome' => 'pending', 'method' => $method];
    }

    public static function syncParentPaymentRefundState(Payment $lockedPayment, ?Order $justRefundedOrder = null): void
    {
        $batchOrders = self::resolveBatchOrders($lockedPayment, false);
        $allRefunded = $batchOrders->isEmpty() || $batchOrders->every(function (Order $ord) use ($justRefundedOrder) {
            if ($justRefundedOrder && $ord->id === $justRefundedOrder->id) {
                return true;
            }
            return $ord->payment_status === 'refunded';
        });

        if ($allRefunded && $lockedPayment->status !== 'refunded') {
            $lockedPayment->update(['status' => 'refunded']);
        }
    }

    private function handleInfoUnlockWebhook(
        InfoUnlock $unlock,
        string $eventId,
        string $event,
        string $razorpayOrderId,
        ?string $razorpayPaymentId,
        ?array $paymentEntity,
        mixed $orderEntity
    ): JsonResponse {
        $expectedPaise = (int) round(((float) $unlock->amount) * 100);
        $expectedCurrency = strtoupper((string) ($unlock->currency ?: 'INR'));
        $verifiedCapture = null;
        $method = is_array($paymentEntity) && !empty($paymentEntity['method']) ? (string) $paymentEntity['method'] : null;

        if ($event === 'payment.captured') {
            $entityError = $this->validateWebhookPaymentEntity(
                $paymentEntity,
                $razorpayPaymentId,
                (string) $unlock->gateway_order_id,
                $expectedPaise,
                'captured',
                $expectedCurrency
            );
            if ($entityError !== null) {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, $razorpayPaymentId);
                return response()->json(['status' => $entityError], 422);
            }

            $apiCheck = self::verifyRazorpayPaymentViaApi((string) $razorpayPaymentId, (string) $unlock->gateway_order_id, $expectedPaise, $expectedCurrency);
            if ($apiCheck['outcome'] === 'transient') {
                $this->recordWebhookTransientFailure($eventId, $event, $razorpayOrderId, $razorpayPaymentId);
                return response()->json(['status' => 'transient_error_retry'], 503);
            }
            if ($apiCheck['outcome'] !== 'captured') {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, $razorpayPaymentId);
                return response()->json(['status' => $apiCheck['reason'] ?? 'payment_not_captured'], 422);
            }
            $verifiedCapture = $apiCheck['payment'];
            $method = $apiCheck['method'] ?: $method;
        } elseif ($event === 'payment.authorized') {
            if (is_array($orderEntity) && isset($orderEntity['id']) && (!is_string($orderEntity['id']) || !hash_equals((string) $unlock->gateway_order_id, $orderEntity['id']))) {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, $razorpayPaymentId);
                return response()->json(['status' => 'order_mismatch'], 422);
            }
            $entityError = $this->validateWebhookPaymentEntity(
                $paymentEntity,
                $razorpayPaymentId,
                (string) $unlock->gateway_order_id,
                $expectedPaise,
                'authorized',
                $expectedCurrency
            );
            if ($entityError !== null) {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, $razorpayPaymentId);
                return response()->json(['status' => $entityError], 422);
            }
        } elseif ($event === 'payment.failed') {
            if (is_array($orderEntity) && isset($orderEntity['id']) && (!is_string($orderEntity['id']) || !hash_equals((string) $unlock->gateway_order_id, $orderEntity['id']))) {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, $razorpayPaymentId);
                return response()->json(['status' => 'order_mismatch'], 422);
            }
            $entityError = $this->validateWebhookPaymentEntity(
                $paymentEntity,
                $razorpayPaymentId,
                (string) $unlock->gateway_order_id,
                $expectedPaise,
                'failed',
                $expectedCurrency
            );
            if ($entityError !== null) {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, $razorpayPaymentId);
                return response()->json(['status' => $entityError], 422);
            }
        } elseif ($event === 'order.paid') {
            $orderPaymentsResult = self::inspectRazorpayOrderPayments($razorpayOrderId, $expectedPaise, $expectedCurrency);
            if ($orderPaymentsResult['outcome'] === 'transient') {
                $this->recordWebhookTransientFailure($eventId, $event, $razorpayOrderId, null);
                return response()->json(['status' => $orderPaymentsResult['reason']], 503);
            }
            if ($orderPaymentsResult['outcome'] !== 'matched') {
                $this->recordWebhookRejected($eventId, $event, $razorpayOrderId, null);
                $body = ['status' => $orderPaymentsResult['reason']];
                if (!empty($orderPaymentsResult['reconciliation_required'])) {
                    $body['reconciliation_required'] = true;
                }
                return response()->json($body, 422);
            }
            $verifiedCapture = $orderPaymentsResult['payment'];
            $razorpayPaymentId = (string) $verifiedCapture['id'];
            $method = !empty($verifiedCapture['method']) ? (string) $verifiedCapture['method'] : $method;
        }

        try {
            $outcome = DB::transaction(function () use ($unlock, $eventId, $event, $razorpayOrderId, $razorpayPaymentId, $method, $paymentEntity, $verifiedCapture) {
                $claim = $this->claimWebhookEvent($eventId, $event, $razorpayOrderId, $razorpayPaymentId);
                if ($claim['halt']) {
                    return ['status' => $claim['status'], 'http' => $claim['http']];
                }
                /** @var WebhookEvent $evt */
                $evt = $claim['event'];

                $lockedUnlock = InfoUnlock::whereKey($unlock->id)->lockForUpdate()->firstOrFail();

                if (in_array($event, ['payment.captured', 'order.paid'], true)) {
                    $expectedPaise = (int) round(((float) $lockedUnlock->amount) * 100);
                    $lockedCurrency = strtoupper((string) ($lockedUnlock->currency ?: 'INR'));
                    $entityError = $this->validateWebhookPaymentEntity(
                        $verifiedCapture,
                        $razorpayPaymentId,
                        (string) $lockedUnlock->gateway_order_id,
                        $expectedPaise,
                        'captured',
                        $lockedCurrency
                    );
                    if ($entityError !== null) {
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => $entityError, 'http' => 422];
                    }
                    if (InfoUnlock::where('gateway_payment_id', $razorpayPaymentId)->where('id', '!=', $lockedUnlock->id)->exists()) {
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => 'duplicate_payment_id', 'http' => 422];
                    }
                    if (!$lockedUnlock->isPaid()) {
                        $lockedUnlock->update([
                            'gateway_payment_id' => $razorpayPaymentId,
                            'payment_method' => $method ?: 'razorpay',
                            'payment_status' => 'paid',
                            'paid_at' => $lockedUnlock->paid_at ?? now(),
                        ]);
                    }
                } elseif ($event === 'payment.failed') {
                    $expectedPaise = (int) round(((float) $lockedUnlock->amount) * 100);
                    $lockedCurrency = strtoupper((string) ($lockedUnlock->currency ?: 'INR'));
                    $entityError = $this->validateWebhookPaymentEntity(
                        $paymentEntity,
                        $razorpayPaymentId,
                        (string) $lockedUnlock->gateway_order_id,
                        $expectedPaise,
                        'failed',
                        $lockedCurrency
                    );
                    if ($entityError !== null) {
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => $entityError, 'http' => 422];
                    }
                    if (InfoUnlock::where('gateway_payment_id', $razorpayPaymentId)->where('id', '!=', $lockedUnlock->id)->exists()) {
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => 'duplicate_payment_id', 'http' => 422];
                    }
                    if (!$lockedUnlock->isPaid()) {
                        $lockedUnlock->update([
                            'gateway_payment_id' => $razorpayPaymentId,
                            'payment_method' => $method ?: $lockedUnlock->payment_method,
                            'payment_status' => 'failed',
                        ]);
                    }
                } elseif ($event === 'payment.authorized') {
                    $expectedPaise = (int) round(((float) $lockedUnlock->amount) * 100);
                    $lockedCurrency = strtoupper((string) ($lockedUnlock->currency ?: 'INR'));
                    $entityError = $this->validateWebhookPaymentEntity(
                        $paymentEntity,
                        $razorpayPaymentId,
                        (string) $lockedUnlock->gateway_order_id,
                        $expectedPaise,
                        'authorized',
                        $lockedCurrency
                    );
                    if ($entityError !== null) {
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => $entityError, 'http' => 422];
                    }
                    if (InfoUnlock::where('gateway_payment_id', $razorpayPaymentId)->where('id', '!=', $lockedUnlock->id)->exists()) {
                        $evt->update(['status' => 'rejected', 'processed_at' => null]);
                        return ['status' => 'duplicate_payment_id', 'http' => 422];
                    }
                    if (!in_array($lockedUnlock->payment_status, ['paid', 'failed'], true)) {
                        $lockedUnlock->update([
                            'gateway_payment_id' => $razorpayPaymentId,
                            'payment_method' => $method ?: $lockedUnlock->payment_method,
                            'payment_status' => 'pending',
                        ]);
                    }
                } else {
                    $evt->update(['status' => 'ignored', 'processed_at' => now()]);
                    return ['status' => 'ignored', 'http' => 200];
                }

                $evt->update(['status' => 'processed', 'processed_at' => now()]);
                return ['status' => 'ok', 'http' => 200];
            });
        } catch (\Throwable $e) {
            $this->recordWebhookTransientFailure($eventId, $event, $razorpayOrderId, $razorpayPaymentId);
            Log::error('Razorpay InfoUnlock webhook transient error', ['unlock_id' => $unlock->id, 'error' => get_class($e)]);
            return response()->json(['status' => 'transient_error_retry'], 503);
        }

        return response()->json(['status' => $outcome['status']], $outcome['http']);
    }

    private function fetchAndVerifyRazorpayPayment(string $razorpayPaymentId, string $expectedOrderId, int $expectedPaise): array
    {
        return self::verifyRazorpayPaymentViaApi($razorpayPaymentId, $expectedOrderId, $expectedPaise);
    }

    private function claimWebhookEvent(string $eventId, string $eventType, ?string $orderId, ?string $paymentId): array
    {
        $existing = WebhookEvent::where('event_id', $eventId)->lockForUpdate()->first();
        if ($existing) {
            if ($existing->event_type !== $eventType) {
                return ['halt' => true, 'status' => 'event_type_mismatch', 'http' => 422];
            }
            if ($existing->status === 'processed') {
                return ['halt' => true, 'status' => 'duplicate_ignored', 'http' => 200];
            }
            if ($existing->status === 'processing') {
                return ['halt' => true, 'status' => 'already_processing', 'http' => 200];
            }
            $existing->update([
                'status' => 'processing',
                'razorpay_order_id' => $orderId ?? $existing->razorpay_order_id,
                'razorpay_payment_id' => $paymentId ?? $existing->razorpay_payment_id,
            ]);
            return ['halt' => false, 'event' => $existing];
        }

        try {
            $created = WebhookEvent::create([
                'event_id' => $eventId,
                'event_type' => $eventType,
                'razorpay_order_id' => $orderId,
                'razorpay_payment_id' => $paymentId,
                'status' => 'processing',
                'processed_at' => null,
            ]);
            return ['halt' => false, 'event' => $created];
        } catch (QueryException) {
            return ['halt' => true, 'status' => 'duplicate_ignored', 'http' => 200];
        }
    }

    private function recordWebhookTransientFailure(string $eventId, string $eventType, ?string $orderId, ?string $paymentId): void
    {
        WebhookEvent::updateOrCreate(
            ['event_id' => $eventId],
            [
                'event_type' => $eventType,
                'razorpay_order_id' => $orderId,
                'razorpay_payment_id' => $paymentId,
                'status' => 'failed_transient',
                'processed_at' => null,
            ]
        );
    }

    private function recordWebhookRejected(string $eventId, string $eventType, ?string $orderId, ?string $paymentId): void
    {
        WebhookEvent::updateOrCreate(
            ['event_id' => $eventId],
            [
                'event_type' => $eventType,
                'razorpay_order_id' => $orderId,
                'razorpay_payment_id' => $paymentId,
                'status' => 'rejected',
                'processed_at' => null,
            ]
        );
    }

    private function markPaymentRecordFailed(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (!in_array($locked->status, ['success', 'refunded'], true)) {
                $locked->update(['status' => 'failed']);
                self::applyOutcomeToBatchOrders($locked, $locked->payment_method ?: 'razorpay', $locked->razorpay_payment_id, 'failed');
            }
        });
    }

    public static function resolveBatchOrders(Payment $payment, bool $byCapturedId = false): Collection
    {
        $lookupIds = array_values(array_unique(array_filter([
            $byCapturedId ? $payment->razorpay_payment_id : null,
            $payment->razorpay_order_id,
            $payment->razorpay_payment_id,
        ])));

        if (!empty($lookupIds)) {
            $batch = Order::where('user_id', $payment->user_id)
                ->where(function ($q) use ($lookupIds, $payment) {
                    $q->whereIn('gateway_payment_id', $lookupIds)
                        ->orWhere('id', $payment->order_id);
                })
                ->orderBy('id')
                ->with('product')
                ->get();
            if ($batch->isNotEmpty()) {
                return $batch;
            }
        }

        return $payment->order ? collect([$payment->order->loadMissing('product')]) : collect();
    }

    public static function applyOutcomeToBatchOrders(Payment $locked, string $verifiedMethod, ?string $razorpayPaymentId, string $finalStatus): void
    {
        $batchIds = self::resolveBatchOrders($locked, false)->pluck('id')->all();
        if (empty($batchIds)) {
            return;
        }

        // Lock all orders in deterministic ID order to avoid deadlocks and duplicate transitions
        $lockedOrders = Order::whereIn('id', $batchIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        // Lock all involved products in deterministic ascending product_id order before adjusting stock
        $productIds = $lockedOrders->pluck('product_id')->filter()->unique()->sort()->values()->all();
        $lockedProducts = !empty($productIds)
            ? Product::whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id')
            : collect();

        $cartDeleteItems = [];

        foreach ($lockedOrders as $lockedOrder) {
            $wasAlreadySettled = in_array($lockedOrder->payment_status, ['paid', 'refunded', 'refund_initiated', 'refund_failed'], true);

            if ($finalStatus === 'success') {
                if ($wasAlreadySettled) {
                    $lockedOrder->update([
                        'payment_method' => $verifiedMethod,
                        'gateway_payment_id' => $razorpayPaymentId ?: $lockedOrder->gateway_payment_id,
                    ]);
                    continue;
                }

                $lockedProduct = $lockedProducts->get($lockedOrder->product_id);
                $isReservationExpired = $lockedOrder->created_at
                    && $lockedOrder->created_at->lt(now()->subMinutes(self::RESERVATION_TTL_MINUTES));

                $otherActiveReserved = ($isReservationExpired && $lockedProduct && $lockedProduct->stock_quantity !== null)
                    ? self::activeReservedStockForProduct($lockedProduct->id, $batchIds)
                    : 0;

                $effectiveAvailableStock = ($lockedProduct && $lockedProduct->stock_quantity !== null)
                    ? ($lockedProduct->stock_quantity - $otherActiveReserved)
                    : null;

                $orderQty = max(1, (int) $lockedOrder->quantity);
                $hasStock = !$lockedProduct
                    || $lockedProduct->stock_quantity === null
                    || ($lockedProduct->inStock() && $effectiveAvailableStock >= $orderQty);

                if ($hasStock && $lockedProduct && $lockedProduct->stock_quantity !== null) {
                    $remaining = $lockedProduct->stock_quantity - $orderQty;
                    if ($remaining < 0) {
                        $hasStock = false;
                    } else {
                        $stockUpdates = $remaining <= 0
                            ? ['is_available' => false, 'availability_status' => 'out_of_stock']
                            : [];
                        $affected = Product::whereKey($lockedProduct->id)
                            ->where('stock_quantity', '>=', $orderQty)
                            ->decrement('stock_quantity', $orderQty, $stockUpdates);
                        if ($affected < 1) {
                            $hasStock = false;
                        } else {
                            $lockedProduct->stock_quantity = $remaining;
                            if ($remaining <= 0) {
                                $lockedProduct->is_available = false;
                                $lockedProduct->availability_status = 'out_of_stock';
                            }
                        }
                    }
                }

                if (!$hasStock) {
                    Log::critical('Oversell prevented at payment capture; cancelling order and queuing refund', [
                        'order_id' => $lockedOrder->id,
                        'product_id' => $lockedOrder->product_id,
                        'reservation_expired' => $isReservationExpired,
                    ]);
                    $lockedOrder->update([
                        'payment_method' => $verifiedMethod,
                        'payment_status' => 'refund_initiated',
                        'order_status' => 'cancelled',
                        'gateway_payment_id' => $razorpayPaymentId ?: $lockedOrder->gateway_payment_id,
                    ]);
                    InitiateOversellRefundJob::dispatch($lockedOrder->id, $isReservationExpired ? 'Reservation expired before payment capture' : 'Insufficient stock at capture')->afterCommit();
                    continue;
                }

                $lockedOrder->update([
                    'payment_method' => $verifiedMethod,
                    'payment_status' => 'paid',
                    'gateway_payment_id' => $razorpayPaymentId ?: $lockedOrder->gateway_payment_id,
                ]);

                SendSellerOrderNotificationJob::dispatch($lockedOrder->id, 'placed')->afterCommit();

                if (str_contains((string) $lockedOrder->notes, '[CART_CHECKOUT]')) {
                    $cartDeleteItems[] = [
                        'product_id' => $lockedOrder->product_id,
                        'selected_size' => $lockedOrder->selected_size,
                        'selected_color' => $lockedOrder->selected_color,
                    ];
                }
            } elseif ($finalStatus === 'failed' && !$wasAlreadySettled) {
                $lockedOrder->update([
                    'payment_method' => $verifiedMethod,
                    'payment_status' => 'failed',
                    'gateway_payment_id' => $razorpayPaymentId ?: $lockedOrder->gateway_payment_id,
                ]);
            }
        }

        if ($finalStatus === 'success' && !empty($cartDeleteItems)) {
            foreach ($cartDeleteItems as $ci) {
                CartItem::where('user_id', $locked->user_id)
                    ->where('product_id', $ci['product_id'])
                    ->where('selected_size', $ci['selected_size'])
                    ->where('selected_color', $ci['selected_color'])
                    ->delete();
            }
        }
    }

    private function razorpayKey(): string
    {
        return (string) config('services.razorpay.key', '');
    }

    private function razorpaySecret(): string
    {
        return (string) config('services.razorpay.secret', '');
    }
}
