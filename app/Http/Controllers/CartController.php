<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Support\CartManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CartController extends Controller
{
    public function index(Request $request): View
    {
        $items = CartManager::items($request);
        [$mrpTotal, $sellingTotal, $discountTotal] = $this->calculateTotals($items);

        $seo = [
            'title' => 'My Shopping Cart | VardanShop',
            'robots' => 'noindex,follow',
        ];

        return view('cart.index', compact('items', 'mrpTotal', 'sellingTotal', 'discountTotal', 'seo'));
    }

    public function checkout(Request $request): View|RedirectResponse
    {
        $items = CartManager::items($request)->filter(fn ($item) => $item->product && $item->product->status === 'approved');
        if ($items->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Your shopping cart is empty.');
        }

        foreach ($items as $item) {
            if (!$item->product->inStock() || ($item->product->stock_quantity !== null && $item->product->stock_quantity < $item->quantity)) {
                return redirect()->route('cart.index')->with('error', "{$item->product->title} does not have enough stock for quantity {$item->quantity}.");
            }
        }

        [$mrpTotal, $sellingTotal, $discountTotal] = $this->calculateTotals($items);
        $user = $request->user();

        $seo = [
            'title' => 'Cart Checkout - Place Order | VardanShop',
            'robots' => 'noindex,nofollow',
        ];

        return view('cart.checkout', compact('items', 'mrpTotal', 'sellingTotal', 'discountTotal', 'user', 'seo'));
    }

    public function placeOrder(Request $request): RedirectResponse
    {
        abort(403, 'Cash on Delivery is disabled. Please pay online via Razorpay.');
    }

    public function checkoutSuccess(Request $request): View|RedirectResponse
    {
        $orderNumbers = $request->session()->get('recent_cart_orders', []);
        if (empty($orderNumbers)) {
            return redirect()->route('seller.dashboard', ['tab' => 'orders']);
        }

        $orders = Order::where('user_id', $request->user()->id)
            ->whereIn('order_number', $orderNumbers)
            ->with('product')
            ->get();

        if ($orders->isEmpty()) {
            return redirect()->route('seller.dashboard', ['tab' => 'orders']);
        }

        $seo = [
            'title' => 'Orders Placed Successfully | VardanShop',
            'robots' => 'noindex,nofollow',
        ];

        return view('cart.checkout-success', compact('orders', 'seo'));
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private function calculateTotals(Collection $items): array
    {
        $mrpTotal = 0;
        $sellingTotal = 0;

        foreach ($items as $item) {
            $p = $item->product;
            if (!$p) {
                continue;
            }
            $price = (float) ($p->price ?? 0);
            $oldPrice = (float) ($p->old_price && $p->old_price > $price ? $p->old_price : $price);
            $mrpTotal += $oldPrice * $item->quantity;
            $sellingTotal += $price * $item->quantity;
        }

        return [$mrpTotal, $sellingTotal, max(0, $mrpTotal - $sellingTotal)];
    }

    public function add(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        if ($product->status !== 'approved' || !$product->inStock()) {
            $msg = 'This product is currently out of stock.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $qty = max(1, (int) $request->input('quantity', 1));
        if ($product->stock_quantity !== null) {
            $qty = min($qty, max(1, $product->stock_quantity));
        }

        $availableSizes = is_array($product->sizes) ? array_values(array_filter($product->sizes)) : [];
        $rawSize = $request->input('selected_size');
        $selectedSize = is_string($rawSize) && trim($rawSize) !== '' ? trim($rawSize) : ($availableSizes[0] ?? null);

        $availableColors = $product->availableColors();
        $rawColor = $request->input('selected_color');
        $selectedColor = is_string($rawColor) && trim($rawColor) !== '' ? trim($rawColor) : ($availableColors[0] ?? null);

        $user = $request->user();

        if ($user) {
            $item = CartItem::where('user_id', $user->id)
                ->where('product_id', $product->id)
                ->where('selected_size', $selectedSize)
                ->where('selected_color', $selectedColor)
                ->first();
            if ($item) {
                $item->update(['quantity' => $item->quantity + $qty]);
            } else {
                CartItem::create([
                    'user_id' => $user->id,
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'selected_size' => $selectedSize,
                    'selected_color' => $selectedColor,
                ]);
            }
        } else {
            $guestKey = CartManager::getGuestKey($request, true);
            $item = CartItem::whereNull('user_id')
                ->where('session_id', $guestKey)
                ->where('product_id', $product->id)
                ->where('selected_size', $selectedSize)
                ->where('selected_color', $selectedColor)
                ->first();

            if ($item) {
                $item->update(['quantity' => $item->quantity + $qty]);
            } else {
                CartItem::create([
                    'session_id' => $guestKey,
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'selected_size' => $selectedSize,
                    'selected_color' => $selectedColor,
                ]);
            }
        }

        $cartCount = CartManager::totalQuantity($request);

        if ($request->expectsJson()) {
            return response()->json([
                'cart_count' => $cartCount,
                'message' => 'Added to cart!',
            ]);
        }

        return back()->with('success', 'Product added to your cart!');
    }

    public function update(Request $request, CartItem $cartItem): RedirectResponse
    {
        $this->authorizeCartItem($request, $cartItem);

        $qty = max(1, (int) $request->input('quantity', 1));
        $product = $cartItem->product;
        if ($product && $product->stock_quantity !== null && $product->stock_quantity > 0) {
            $qty = min($qty, $product->stock_quantity);
        }

        $cartItem->update(['quantity' => $qty]);

        return back()->with('success', 'Cart quantity updated.');
    }

    public function remove(Request $request, CartItem $cartItem): RedirectResponse
    {
        $this->authorizeCartItem($request, $cartItem);
        $cartItem->delete();

        return back()->with('success', 'Item removed from cart.');
    }

    private function authorizeCartItem(Request $request, CartItem $cartItem): void
    {
        $user = $request->user();
        if ($user && $cartItem->user_id === $user->id) {
            return;
        }
        $guestKey = CartManager::getGuestKey($request);
        if (!$user && $guestKey && $cartItem->session_id === $guestKey) {
            return;
        }
        abort(403, 'Unauthorized cart action.');
    }
}
