<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductReview;
use App\Support\PublicImageUploader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProductReviewController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        if ($product->status !== 'approved') {
            abort(404);
        }

        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:3', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = PublicImageUploader::save($request->file('image'), 'reviews');
        }

        ProductReview::create([
            'product_id' => $product->id,
            'user_id' => $request->user()->id,
            'reviewer_name' => $request->user()->name,
            'rating' => $data['rating'],
            'comment' => $data['comment'],
            'image' => $imagePath,
            'is_visible' => true,
        ]);

        $this->recalculateProductRating($product);

        return back()->with('success', 'Thank you! Your review has been submitted.');
    }

    public function toggleVisibility(Request $request, ProductReview $review): RedirectResponse
    {
        $product = $review->product;
        $user = $request->user();

        if (!$user || (!$user->isAdmin() && $product->user_id !== $user->id)) {
            abort(403);
        }

        $review->update(['is_visible' => !$review->is_visible]);
        $this->recalculateProductRating($product);

        return back()->with('success', 'Review visibility updated.');
    }

    private function recalculateProductRating(Product $product): void
    {
        $visible = $product->reviews()->where('is_visible', true);
        $count = $visible->count();
        $avg = $count > 0 ? round((float) $visible->avg('rating'), 2) : 4.30;

        $product->update([
            'rating_avg' => $avg,
            'reviews_count' => $count,
        ]);
    }
}
