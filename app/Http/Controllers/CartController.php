<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Product;
use App\Support\CartManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function index(Request $request): View
    {
        $items = CartManager::items($request);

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

        $discountTotal = max(0, $mrpTotal - $sellingTotal);

        $seo = [
            'title' => 'My Shopping Cart | VardanStore',
            'robots' => 'noindex,follow',
        ];

        return view('cart.index', compact('items', 'mrpTotal', 'sellingTotal', 'discountTotal', 'seo'));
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

        $user = $request->user();

        if ($user) {
            $item = CartItem::where('user_id', $user->id)
                ->where('product_id', $product->id)
                ->where('selected_size', $selectedSize)
                ->first();
            if ($item) {
                $item->update(['quantity' => $item->quantity + $qty]);
            } else {
                CartItem::create([
                    'user_id' => $user->id,
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'selected_size' => $selectedSize,
                ]);
            }
        } else {
            $guestKey = CartManager::getGuestKey($request, true);
            $item = CartItem::whereNull('user_id')
                ->where('session_id', $guestKey)
                ->where('product_id', $product->id)
                ->where('selected_size', $selectedSize)
                ->first();

            if ($item) {
                $item->update(['quantity' => $item->quantity + $qty]);
            } else {
                CartItem::create([
                    'session_id' => $guestKey,
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'selected_size' => $selectedSize,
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
