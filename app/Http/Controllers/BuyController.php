<?php

namespace App\Http\Controllers;

use App\Mail\SellerOrderNotificationMail;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        if ($product->status !== 'approved') {
            abort(404);
        }

        if (!$product->inStock()) {
            return back()->with('error', 'This product is currently out of stock.');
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
            'payment_method' => ['required', 'in:online,cod'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $fullAddress = trim("{$data['house_no']}, {$data['road_area']}, {$data['subdistrict']}, {$data['district']} - {$data['pincode']}");

        $order = DB::transaction(function () use ($request, $product, $data, $fullAddress) {
            $lockedProduct = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

            if (!$lockedProduct->inStock() || ($lockedProduct->stock_quantity !== null && $lockedProduct->stock_quantity < $data['quantity'])) {
                abort(422, 'Requested quantity exceeds available stock.');
            }

            $unitPrice = (float) ($lockedProduct->price ?? 0);
            $oldUnitPrice = (float) ($lockedProduct->old_price && $lockedProduct->old_price > $unitPrice ? $lockedProduct->old_price : $unitPrice);
            $totalAmount = round($unitPrice * $data['quantity'], 2);
            $discountAmount = round(($oldUnitPrice - $unitPrice) * $data['quantity'], 2);

            $order = Order::create([
                'order_number' => 'ORD-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6)),
                'product_id' => $lockedProduct->id,
                'user_id' => $request->user()?->id,
                'buyer_name' => $data['buyer_name'],
                'buyer_phone' => $data['buyer_phone'],
                'buyer_email' => $data['buyer_email'] ?? $request->user()->email,
                'shipping_address' => $fullAddress,
                'house_no' => $data['house_no'],
                'road_area' => $data['road_area'],
                'pincode' => $data['pincode'],
                'subdistrict' => $data['subdistrict'],
                'district' => $data['district'],
                'city' => $data['district'],
                'address_type' => $data['address_type'] ?? ($request->user()?->address_type ?: 'home'),
                'selected_size' => $data['selected_size'] ?? null,
                'selected_color' => $data['selected_color'] ?? null,
                'notes' => $data['notes'] ?? null,
                'quantity' => $data['quantity'],
                'unit_price' => $unitPrice,
                'total_amount' => $totalAmount,
                'discount_amount' => $discountAmount,
                'payment_method' => $data['payment_method'],
                'payment_status' => 'pending',
                'order_status' => 'pending',
            ]);

            $lockedProduct->decrementStock((int) $data['quantity']);

            return $order;
        });

        self::notifySeller($order, 'placed');

        $request->session()->put('recent_order_' . $order->order_number, true);

        return redirect()
            ->route('orders.receipt', $order->order_number)
            ->with('success', 'Order placed successfully! Order reference: ' . $order->order_number);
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

        DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($lockedOrder->order_status === 'cancelled') {
                return;
            }

            $lockedOrder->update(['order_status' => 'cancelled']);

            // Restore product stock if tracked
            if ($lockedOrder->product && $lockedOrder->product->stock_quantity !== null) {
                $p = Product::whereKey($lockedOrder->product_id)->lockForUpdate()->first();
                if ($p) {
                    $p->stock_quantity = $p->stock_quantity + $lockedOrder->quantity;
                    if ($p->stock_quantity > 0) {
                        $p->is_available = true;
                        $p->availability_status = 'available';
                    }
                    $p->save();
                }
            }
        });

        self::notifySeller($order->fresh('product.user'), 'cancelled');

        return back()->with('success', "Order {$order->order_number} has been cancelled and seller has been notified.");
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

    public function updateOrderStatus(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();
        if (!$user->isAdmin() && $order->product?->user_id !== $user->id) {
            abort(403, 'Unauthorized to update this order status.');
        }

        if ($order->order_status === 'cancelled') {
            return back()->with('error', 'Cancelled orders cannot be updated.');
        }

        $data = $request->validate([
            'order_status' => ['required', 'in:pending,confirmed,dispatched,delivered'],
        ]);

        $updates = ['order_status' => $data['order_status']];
        if ($data['order_status'] === 'delivered') {
            $updates['delivered_at'] = $order->delivered_at ?? now();
            if ($order->payment_method === 'cod') {
                $updates['payment_status'] = 'paid';
            }
        }

        $order->update($updates);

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
}
