<?php

namespace App\Support;

use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WishlistManager
{
    public const SESSION_KEY = 'wishlist_guest_key';

    public static function getGuestKey(Request $request, bool $create = false): ?string
    {
        $key = $request->session()->get(self::SESSION_KEY);
        if (!is_string($key) || $key === '') {
            if (!$create) {
                return null;
            }
            $key = 'wl_' . Str::random(32);
            $request->session()->put(self::SESSION_KEY, $key);
        }
        return $key;
    }

    public static function productIds(Request $request): array
    {
        if ($user = $request->user()) {
            return Wishlist::where('user_id', $user->id)->pluck('product_id')->toArray();
        }
        $key = self::getGuestKey($request);
        if (!$key) {
            return [];
        }
        return Wishlist::whereNull('user_id')->where('session_id', $key)->pluck('product_id')->toArray();
    }

    public static function count(Request $request): int
    {
        if ($user = $request->user()) {
            return Wishlist::where('user_id', $user->id)->count();
        }
        $key = self::getGuestKey($request);
        if (!$key) {
            return 0;
        }
        return Wishlist::whereNull('user_id')->where('session_id', $key)->count();
    }

    public static function mergeGuestIntoUser(Request $request, User $user): void
    {
        $key = self::getGuestKey($request);
        if (!$key) {
            return;
        }
        $items = Wishlist::whereNull('user_id')->where('session_id', $key)->get();
        foreach ($items as $item) {
            Wishlist::firstOrCreate([
                'user_id' => $user->id,
                'product_id' => $item->product_id,
            ]);
            $item->delete();
        }
    }
}
