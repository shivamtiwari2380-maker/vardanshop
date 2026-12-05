<?php

namespace App\Support;

use App\Models\CartItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CartManager
{
    public const SESSION_KEY = 'cart_guest_key';

    public static function getGuestKey(Request $request, bool $create = false): ?string
    {
        $key = $request->session()->get(self::SESSION_KEY);
        if (!is_string($key) || $key === '') {
            if (!$create) {
                return null;
            }
            $key = 'cart_' . Str::random(32);
            $request->session()->put(self::SESSION_KEY, $key);
        }
        return $key;
    }

    public static function items(Request $request): Collection
    {
        if ($user = $request->user()) {
            return CartItem::with('product.category', 'product.subcategory', 'product.user')
                ->where('user_id', $user->id)
                ->get();
        }
        $key = self::getGuestKey($request);
        if (!$key) {
            return collect();
        }
        return CartItem::with('product.category', 'product.subcategory', 'product.user')
            ->whereNull('user_id')
            ->where('session_id', $key)
            ->get();
    }

    public static function totalQuantity(Request $request): int
    {
        if ($user = $request->user()) {
            return (int) CartItem::where('user_id', $user->id)->sum('quantity');
        }
        $key = self::getGuestKey($request);
        if (!$key) {
            return 0;
        }
        return (int) CartItem::whereNull('user_id')->where('session_id', $key)->sum('quantity');
    }

    public static function mergeGuestIntoUser(Request $request, User $user): void
    {
        $key = self::getGuestKey($request);
        if (!$key) {
            return;
        }
        $guestItems = CartItem::whereNull('user_id')->where('session_id', $key)->get();
        foreach ($guestItems as $guestItem) {
            $existing = CartItem::where('user_id', $user->id)
                ->where('product_id', $guestItem->product_id)
                ->where('selected_size', $guestItem->selected_size)
                ->first();
            if ($existing) {
                $existing->increment('quantity', $guestItem->quantity);
                $guestItem->delete();
            } else {
                $guestItem->update(['user_id' => $user->id, 'session_id' => null]);
            }
        }
    }
}
