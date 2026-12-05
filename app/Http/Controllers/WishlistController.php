<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Wishlist;
use App\Support\WishlistManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WishlistController extends Controller
{
    public function index(Request $request): View
    {
        $productIds = WishlistManager::productIds($request);

        $products = Product::query()
            ->approved()
            ->whereIn('id', $productIds)
            ->with(['category', 'subcategory'])
            ->latest()
            ->paginate(12);

        $seo = [
            'title' => 'My Wishlist | InfoBazaar',
            'description' => 'Saved products, real estate properties, and wholesale lots in your wishlist.',
            'robots' => 'noindex,follow',
        ];

        return view('wishlist.index', compact('products', 'seo'));
    }

    public function toggle(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        if ($user) {
            $existing = Wishlist::where('user_id', $user->id)->where('product_id', $product->id)->first();
            if ($existing) {
                $existing->delete();
                $wishlisted = false;
            } else {
                Wishlist::create(['user_id' => $user->id, 'product_id' => $product->id]);
                $wishlisted = true;
            }
        } else {
            $guestKey = WishlistManager::getGuestKey($request, true);
            $existing = Wishlist::whereNull('user_id')
                ->where('session_id', $guestKey)
                ->where('product_id', $product->id)
                ->first();

            if ($existing) {
                $existing->delete();
                $wishlisted = false;
            } else {
                Wishlist::create(['session_id' => $guestKey, 'product_id' => $product->id]);
                $wishlisted = true;
            }
        }

        $count = WishlistManager::count($request);

        if ($request->expectsJson()) {
            return response()->json([
                'wishlisted' => $wishlisted,
                'count' => $count,
                'message' => $wishlisted ? 'Added to wishlist.' : 'Removed from wishlist.',
            ]);
        }

        return back()->with('success', $wishlisted ? 'Product added to your wishlist.' : 'Product removed from wishlist.');
    }
}
