<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\WishlistManager;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function show(Request $request, Product $product): View
    {
        $user = $request->user();
        if ($product->status !== 'approved' && (!$user || (!$user->isAdmin() && $user->id !== $product->user_id))) {
            abort(404);
        }

        $product->load(['category', 'subcategory', 'user']);
        $product->increment('views_count');

        $canModerateReviews = $user && ($user->isAdmin() || $user->id === $product->user_id);

        $reviews = $canModerateReviews
            ? $product->reviews()->get()
            : $product->visibleReviews()->get();

        $wishlistIds = WishlistManager::productIds($request);
        $isWishlisted = in_array($product->id, $wishlistIds, true);

        // Similar products in the same category/subcategory
        $relatedProducts = Product::query()
            ->approved()
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->with(['category', 'subcategory', 'user'])
            ->latest()
            ->take(4)
            ->get();

        // More products from the same Company / Seller
        $companyName = $product->company_name;
        $companyProducts = Product::query()
            ->approved()
            ->where('id', '!=', $product->id)
            ->where(function ($q) use ($product, $companyName) {
                $q->where('user_id', $product->user_id);
                if ($companyName) {
                    $q->orWhere('company_name', $companyName);
                }
            })
            ->with(['category', 'subcategory', 'user'])
            ->latest()
            ->take(4)
            ->get();

        $defaultQty = max(1, (int) $request->query('qty', 1));

        $seo = [
            'title' => $product->seo_title,
            'description' => $product->seo_description,
            'keywords' => $product->meta_keywords ?: "{$product->category?->name}, {$product->subcategory?->name}, {$product->displayCompanyName()}",
            'canonical' => route('products.show', $product),
            'image' => $product->imageUrl(),
            'type' => 'product',
        ];

        return view('products.show', compact(
            'product',
            'defaultQty',
            'reviews',
            'canModerateReviews',
            'isWishlisted',
            'wishlistIds',
            'relatedProducts',
            'companyProducts',
            'seo'
        ));
    }
}
