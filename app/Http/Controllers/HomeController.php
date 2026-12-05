<?php

namespace App\Http\Controllers;

use App\Models\BrandLogo;
use App\Models\Category;
use App\Models\HomeBanner;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\Subcategory;
use App\Support\WishlistManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(Request $request): View
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->with(['activeSubcategories' => function ($q) {
                $q->withCount(['products' => fn ($pq) => $pq->approved()]);
            }])
            ->withCount(['products' => fn ($q) => $q->approved()])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        // Real Estate products must ONLY open when clicking the Real Estate category, never on Home feed
        $swipeProducts = Product::query()
            ->approved()
            ->nonRealEstate()
            ->with(['category', 'subcategory', 'user'])
            ->orderByDesc('is_featured')
            ->latest()
            ->take(10)
            ->get();

        $featuredProducts = Product::query()
            ->approved()
            ->nonRealEstate()
            ->with(['category', 'subcategory', 'user'])
            ->orderByDesc('is_featured')
            ->latest()
            ->take(8)
            ->get();

        $latestProducts = Product::query()
            ->approved()
            ->nonRealEstate()
            ->with(['category', 'subcategory', 'user'])
            ->latest()
            ->take(8)
            ->get();

        // Single-line Subcategories Strip with images (non-Real-Estate e-commerce subcategories)
        $subcategoriesStrip = Subcategory::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true)->where('slug', '!=', 'real-estate'))
            ->with('category')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->take(12)
            ->get();

        $banners = HomeBanner::query()
            ->where('is_active', true)
            ->orderBy('slot')
            ->take(4)
            ->get();

        $brands = BrandLogo::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $wishlistIds = WishlistManager::productIds($request);

        $seo = [
            'title' => SiteSetting::getValue('default_meta_title', 'VardanStore - Online Shopping for Fashion, Electronics & More'),
            'description' => SiteSetting::getValue('default_meta_description', 'Shop verified brands & authorized sellers on VardanStore with fast delivery and secure Razorpay checkout.'),
            'keywords' => SiteSetting::getValue('default_meta_keywords', 'VardanStore, online shopping, fashion, electronics, ethnic wear, western dress'),
            'canonical' => route('home'),
            'type' => 'website',
        ];

        return view('home', compact(
            'categories',
            'banners',
            'brands',
            'swipeProducts',
            'subcategoriesStrip',
            'featuredProducts',
            'latestProducts',
            'wishlistIds',
            'seo'
        ));
    }

    public function catalog(Request $request): View
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->with('activeSubcategories')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $query = Product::query()
            ->approved()
            ->with(['category', 'subcategory', 'user']);

        $activeCategory = null;
        $activeSubcategory = null;

        if ($catSlug = $request->string('category')->toString()) {
            $activeCategory = Category::where('slug', $catSlug)->where('is_active', true)->first();
            if ($activeCategory) {
                $query->where('category_id', $activeCategory->id);
            }
        }

        if ($subSlug = $request->string('subcategory')->toString()) {
            $activeSubcategory = Subcategory::where('slug', $subSlug)->where('is_active', true)->first();
            if ($activeSubcategory) {
                $query->where('subcategory_id', $activeSubcategory->id);
                $activeCategory = $activeCategory ?: $activeSubcategory->category;
            }
        }

        // If user didn't explicitly pick Real Estate, exclude Real Estate from general catalog feed
        if (!$activeCategory || $activeCategory->slug !== 'real-estate') {
            if (!$activeCategory) {
                $query->nonRealEstate();
            }
        }

        $q = trim($request->string('q')->toString());
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('company_name', 'like', "%{$q}%")
                    ->orWhere('public_summary', 'like', "%{$q}%")
                    ->orWhere('material', 'like', "%{$q}%")
                    ->orWhere('color', 'like', "%{$q}%")
                    ->orWhere('highlights', 'like', "%{$q}%")
                    ->orWhere('city', 'like', "%{$q}%")
                    ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', "%{$q}%"))
                    ->orWhereHas('subcategory', fn ($sq) => $sq->where('name', 'like', "%{$q}%"));
            });
        }

        if ($request->boolean('available_only')) {
            $query->where('is_available', true)->where('availability_status', '!=', 'out_of_stock');
        }

        match ($request->string('sort')->toString()) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'popular' => $query->orderByDesc('views_count'),
            default => $query->orderByDesc('is_featured')->latest(),
        };

        $products = $query->paginate(12)->withQueryString();

        // Smart Search fallback: show similar/suggested products if exact search yields 0 results
        $similarProducts = collect();
        if ($products->isEmpty()) {
            $words = collect(preg_split('/[\s,\-]+/', $q))
                ->filter(fn ($w) => mb_strlen(trim($w)) >= 2)
                ->values();

            if ($words->isNotEmpty()) {
                $simQuery = Product::query()
                    ->approved()
                    ->nonRealEstate()
                    ->with(['category', 'subcategory', 'user'])
                    ->where(function ($sub) use ($words) {
                        foreach ($words as $word) {
                            $sub->orWhere('title', 'like', "%{$word}%")
                                ->orWhere('public_summary', 'like', "%{$word}%")
                                ->orWhere('material', 'like', "%{$word}%")
                                ->orWhere('color', 'like', "%{$word}%")
                                ->orWhere('highlights', 'like', "%{$word}%")
                                ->orWhere('company_name', 'like', "%{$word}%")
                                ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', "%{$word}%"))
                                ->orWhereHas('subcategory', fn ($sq) => $sq->where('name', 'like', "%{$word}%"));
                        }
                    });

                $similarProducts = $simQuery->orderByDesc('is_featured')->latest()->take(8)->get();
            }

            // If still empty, suggest top featured / popular products so user always discovers relevant stock
            if ($similarProducts->isEmpty()) {
                $similarProducts = Product::query()
                    ->approved()
                    ->nonRealEstate()
                    ->with(['category', 'subcategory', 'user'])
                    ->orderByDesc('is_featured')
                    ->latest()
                    ->take(8)
                    ->get();
            }
        }

        $wishlistIds = WishlistManager::productIds($request);

        $seo = [
            'title' => $activeSubcategory?->seo_title ?? $activeCategory?->seo_title ?? 'Shop Products | VardanStore',
            'description' => $activeSubcategory?->seo_description ?? $activeCategory?->seo_description ?? 'Shop verified products across categories on VardanStore.',
            'keywords' => $activeSubcategory?->meta_keywords ?? $activeCategory?->meta_keywords ?? SiteSetting::getValue('default_meta_keywords'),
            'canonical' => $request->fullUrl(),
        ];

        return view('catalog.index', compact(
            'categories',
            'products',
            'similarProducts',
            'activeCategory',
            'activeSubcategory',
            'wishlistIds',
            'seo'
        ));
    }

    public function category(Request $request, Category $category): View
    {
        if (!$category->is_active) {
            abort(404);
        }

        $category->load(['activeSubcategories' => function ($q) {
            $q->withCount(['products' => fn ($pq) => $pq->approved()]);
        }]);

        $query = Product::query()
            ->approved()
            ->where('category_id', $category->id)
            ->with(['category', 'subcategory', 'user']);

        $activeSubcategory = null;
        if ($subSlug = $request->string('subcategory')->toString()) {
            $activeSubcategory = $category->activeSubcategories->firstWhere('slug', $subSlug);
            if ($activeSubcategory) {
                $query->where('subcategory_id', $activeSubcategory->id);
            }
        }

        if ($request->boolean('available_only')) {
            $query->where('is_available', true);
        }

        $products = $query->orderByDesc('is_featured')->latest()->paginate(12)->withQueryString();
        $wishlistIds = WishlistManager::productIds($request);

        $seo = [
            'title' => $activeSubcategory?->seo_title ?? $category->seo_title,
            'description' => $activeSubcategory?->seo_description ?? $category->seo_description,
            'keywords' => $activeSubcategory?->meta_keywords ?? $category->meta_keywords,
            'canonical' => route('category.show', $category),
        ];

        return view('catalog.category', compact('category', 'activeSubcategory', 'products', 'wishlistIds', 'seo'));
    }

    public function subcategoriesJson(Category $category): JsonResponse
    {
        $subs = $category->activeSubcategories()
            ->withCount(['products' => fn ($q) => $q->approved()])
            ->get(['id', 'category_id', 'name', 'slug', 'description', 'image']);

        return response()->json([
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'url' => route('category.show', $category),
            ],
            'subcategories' => $subs->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'slug' => $s->slug,
                'image' => $s->imageUrl(),
                'products_count' => $s->products_count,
                'url' => route('catalog.index', ['category' => $category->slug, 'subcategory' => $s->slug]),
            ]),
        ]);
    }
}
