<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\Subcategory;
use App\Models\User;
use App\Support\PublicImageUploader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SellerListingController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $listings = Product::where('user_id', $user->id)
            ->with(['category', 'subcategory'])
            ->latest()
            ->paginate(10);

        $ordersForSeller = Order::whereHas('product', fn ($q) => $q->where('user_id', $user->id))
            ->with('product')
            ->latest()
            ->take(15)
            ->get();

        $myOrders = Order::where('user_id', $user->id)
            ->with('product')
            ->latest()
            ->take(15)
            ->get();

        $activeTab = $request->query('tab', $user->isSeller() ? 'products' : 'profile');

        $seo = [
            'title' => 'My Account | VardanShop',
            'robots' => 'noindex,nofollow',
        ];

        return view('seller.dashboard', compact('listings', 'ordersForSeller', 'myOrders', 'activeTab', 'seo'));
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['required', 'string', 'min:8', 'max:25', Rule::unique('users', 'phone')->ignore($user->id)],
            'gender' => ['nullable', 'in:male,female,other'],
        ]);

        $user->update($data);

        return redirect()->route('seller.dashboard', ['tab' => 'profile'])->with('success', 'Profile updated successfully!');
    }

    public function updateAddress(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'address' => ['required', 'string', 'max:300'],
            'city' => ['required', 'string', 'max:100'],
            'pincode' => ['required', 'string', 'min:4', 'max:15'],
            'subdistrict' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'address_type' => ['required', 'in:home,work,office'],
        ]);

        $user->update($data);

        return redirect()->route('seller.dashboard', ['tab' => 'address'])->with('success', 'Default delivery address saved!');
    }

    public function create(): View
    {
        $categories = Category::where('is_active', true)
            ->with('activeSubcategories')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $defaultUnlockPrice = SiteSetting::getValue('default_unlock_price', '100');
        $wholesalers = request()->user()->isAdmin()
            ? User::whereIn('role', ['seller', 'admin'])->orderBy('name')->get()
            : collect();

        $seo = [
            'title' => 'Add Product | VardanShop',
            'robots' => 'noindex,nofollow',
        ];

        return view('seller.create', compact('categories', 'defaultUnlockPrice', 'wholesalers', 'seo'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateProduct($request);

        $subcategory = Subcategory::where('id', $data['subcategory_id'])
            ->where('category_id', $data['category_id'])
            ->firstOrFail();

        // Store 4 separate directional images (Front, Back, Right, Left) directly in public/images/products/
        $storedPaths = [];
        $slotNames = ['image_front', 'image_back', 'image_right', 'image_left'];
        foreach ($slotNames as $slot) {
            if ($request->hasFile($slot)) {
                $storedPaths[] = PublicImageUploader::save($request->file($slot), 'products');
            }
        }

        if (empty($storedPaths) && $request->hasFile('images')) {
            foreach (array_slice($request->file('images'), 0, 4) as $file) {
                $storedPaths[] = PublicImageUploader::save($file, 'products');
            }
        } elseif (empty($storedPaths) && $request->hasFile('image')) {
            $storedPaths[] = PublicImageUploader::save($request->file('image'), 'products');
        }

        $mainImage = $storedPaths[0] ?? null;
        $gallery = array_slice($storedPaths, 1, 3);

        $ownerId = $request->user()->isAdmin() && !empty($data['wholesaler_user_id'])
            ? $data['wholesaler_user_id']
            : $request->user()->id;

        $ownerUser = User::find($ownerId);
        $status = $request->user()->isAdmin() ? 'approved' : 'pending';
        $stockQty = isset($data['stock_quantity']) ? (int) $data['stock_quantity'] : null;
        $isAvailable = $data['availability_status'] !== 'out_of_stock' && ($stockQty === null || $stockQty > 0);
        $sizes = array_values(array_filter($data['sizes'] ?? []));
        $resolvedColor = $this->resolveProductColor($data);

        $slug = Str::slug($data['title']) . '-' . strtolower(Str::random(5));

        Product::create([
            'user_id' => $ownerId,
            'category_id' => $data['category_id'],
            'subcategory_id' => $subcategory->id,
            'title' => $data['title'],
            'company_name' => $data['company_name'] ?? ($ownerUser?->company_name ?: $ownerUser?->name),
            'slug' => $slug,
            'listing_type' => $data['listing_type'],
            'image' => $mainImage,
            'gallery' => $gallery,
            'public_summary' => $data['public_summary'],
            'highlights' => $data['highlights'] ?? null,
            'sizes' => !empty($sizes) ? $sizes : null,
            'material' => $data['material'] ?? null,
            'color' => $resolvedColor,
            'sleeve_pattern' => $data['sleeve_pattern'] ?? null,
            'fit_shape' => $data['fit_shape'] ?? null,
            'price' => $data['price'],
            'old_price' => $data['old_price'] ?? null,
            'price_unit' => $data['price_unit'] ?? 'per unit',
            'info_unlock_price' => 100,
            'is_available' => $isAvailable,
            'availability_status' => $isAvailable ? $data['availability_status'] : 'out_of_stock',
            'stock_quantity' => $stockQty,
            'min_order_quantity' => $data['min_order_quantity'] ?? '1 Unit',
            'delivery_days' => (int) ($data['delivery_days'] ?? 4),
            'return_days' => isset($data['return_days']) ? (int) $data['return_days'] : 7,
            'city' => $data['city'] ?? ($ownerUser?->city ?: 'India'),
            'state' => $data['state'] ?? ($ownerUser?->district ?: 'India'),
            'seller_contact_name' => $data['seller_contact_name'] ?? ($ownerUser?->name ?: 'Seller'),
            'seller_phone' => $data['seller_phone'] ?? ($ownerUser?->phone ?: ''),
            'seller_whatsapp' => $data['seller_whatsapp'] ?? null,
            'seller_email' => $data['seller_email'] ?? $ownerUser?->email,
            'exact_address' => $data['exact_address'] ?? (
                collect([
                    $ownerUser?->address,
                    $ownerUser?->city,
                    $ownerUser?->district,
                    $ownerUser?->pincode ? 'PIN ' . $ownerUser->pincode : null,
                ])->filter()->implode(', ') ?: 'Verified Seller Warehouse'
            ),
            'private_details' => $data['private_details'] ?? ($data['highlights'] ?? $data['public_summary']),
            'status' => $status,
            'show_reviews' => $request->boolean('show_reviews', true),
            'rating_avg' => (float) ($data['rating_avg'] ?? 4.3),
            'reviews_count' => (int) ($data['reviews_count'] ?? 0),
            'meta_title' => ($data['meta_title'] ?? null) ?: "{$data['title']} | VardanShop",
            'meta_description' => ($data['meta_description'] ?? null) ?: Str::limit($data['public_summary'], 155),
            'meta_keywords' => $data['meta_keywords'] ?? null,
        ]);

        return redirect()
            ->route('seller.dashboard')
            ->with('success', $status === 'approved'
                ? 'Product published on VardanShop!'
                : 'Product submitted! It is sent to Admin for review and will go live after Admin approval.');
    }

    public function edit(Product $product): View
    {
        Gate::authorize('update', $product);

        $categories = Category::where('is_active', true)
            ->with('activeSubcategories')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $wholesalers = request()->user()->isAdmin()
            ? User::whereIn('role', ['seller', 'admin'])->orderBy('name')->get()
            : collect();

        $seo = [
            'title' => "Edit Product: {$product->title} | VardanShop",
            'robots' => 'noindex,nofollow',
        ];

        return view('seller.edit', compact('product', 'categories', 'wholesalers', 'seo'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        Gate::authorize('update', $product);

        $data = $this->validateProduct($request, true);

        $subcategory = Subcategory::where('id', $data['subcategory_id'])
            ->where('category_id', $data['category_id'])
            ->firstOrFail();

        $mainImage = $product->image;
        $gallery = is_array($product->gallery) ? array_values($product->gallery) : [];

        // Handle individual 4-side image slots cleanly (Front, Back, Right, Left) inside public/images/products/
        if ($request->hasFile('image_front')) {
            PublicImageUploader::deleteIfUploaded($mainImage, 'products');
            $mainImage = PublicImageUploader::save($request->file('image_front'), 'products');
        }

        foreach (['image_back' => 0, 'image_right' => 1, 'image_left' => 2] as $slot => $idx) {
            if ($request->hasFile($slot)) {
                PublicImageUploader::deleteIfUploaded($gallery[$idx] ?? null, 'products');
                $gallery[$idx] = PublicImageUploader::save($request->file($slot), 'products');
            }
        }

        // Backward fallback if images[] was sent
        if ($request->hasFile('images')) {
            $storedPaths = [];
            foreach (array_slice($request->file('images'), 0, 4) as $file) {
                $storedPaths[] = PublicImageUploader::save($file, 'products');
            }
            $mainImage = $storedPaths[0] ?? $mainImage;
            $gallery = array_slice($storedPaths, 1, 3);
        }

        $ownerId = $request->user()->isAdmin() && !empty($data['wholesaler_user_id'])
            ? $data['wholesaler_user_id']
            : $product->user_id;

        $stockQty = isset($data['stock_quantity']) ? (int) $data['stock_quantity'] : $product->stock_quantity;
        $isAvailable = $data['availability_status'] !== 'out_of_stock' && ($stockQty === null || $stockQty > 0);
        $sizes = array_values(array_filter($data['sizes'] ?? []));
        $resolvedColor = $this->resolveProductColor($data);

        $product->update([
            'user_id' => $ownerId,
            'category_id' => $data['category_id'],
            'subcategory_id' => $subcategory->id,
            'title' => $data['title'],
            'company_name' => $data['company_name'] ?? $product->company_name,
            'listing_type' => $data['listing_type'],
            'image' => $mainImage,
            'gallery' => array_values(array_filter($gallery)),
            'public_summary' => $data['public_summary'],
            'highlights' => $data['highlights'] ?? $product->highlights,
            'sizes' => !empty($sizes) ? $sizes : $product->sizes,
            'material' => $data['material'] ?? $product->material,
            'color' => $resolvedColor ?? $product->color,
            'sleeve_pattern' => $data['sleeve_pattern'] ?? $product->sleeve_pattern,
            'fit_shape' => $data['fit_shape'] ?? $product->fit_shape,
            'price' => $data['price'],
            'old_price' => $data['old_price'] ?? null,
            'price_unit' => $data['price_unit'] ?? $product->price_unit,
            'is_available' => $isAvailable,
            'availability_status' => $isAvailable ? $data['availability_status'] : 'out_of_stock',
            'stock_quantity' => $stockQty,
            'delivery_days' => (int) ($data['delivery_days'] ?? $product->delivery_days ?? 4),
            'return_days' => isset($data['return_days']) ? (int) $data['return_days'] : ($product->return_days ?? 7),
            'city' => $data['city'] ?? $product->city,
            'state' => $data['state'] ?? $product->state,
            'seller_contact_name' => $data['seller_contact_name'] ?? $product->seller_contact_name,
            'seller_phone' => $data['seller_phone'] ?? $product->seller_phone,
            'seller_email' => $data['seller_email'] ?? $product->seller_email,
            'exact_address' => $data['exact_address'] ?? $product->exact_address,
            'private_details' => $data['private_details'] ?? $product->private_details,
            'status' => $request->user()->isAdmin() ? $product->status : 'pending',
            'show_reviews' => $request->boolean('show_reviews'),
            'rating_avg' => isset($data['rating_avg']) ? (float) $data['rating_avg'] : $product->rating_avg,
            'meta_title' => ($data['meta_title'] ?? null) ?: $product->meta_title,
            'meta_description' => ($data['meta_description'] ?? null) ?: $product->meta_description,
            'meta_keywords' => $data['meta_keywords'] ?? $product->meta_keywords,
        ]);

        return redirect()->route('seller.dashboard')->with('success', 'Product updated successfully.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        Gate::authorize('delete', $product);

        foreach (array_merge([$product->image], is_array($product->gallery) ? $product->gallery : []) as $path) {
            PublicImageUploader::deleteIfUploaded($path, 'products');
        }

        $product->delete();

        return redirect()->route('seller.dashboard')->with('success', 'Product deleted.');
    }

    private function validateProduct(Request $request, bool $isUpdate = false): array
    {
        return $request->validate([
            'wholesaler_user_id' => ['nullable', 'exists:users,id'],
            'category_id' => ['required', 'exists:categories,id'],
            'subcategory_id' => ['required', 'exists:subcategories,id'],
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'company_name' => ['required', 'string', 'min:2', 'max:150'],
            'listing_type' => ['required', 'in:wholesale,retail,property,service'],
            'image_front' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'image_back' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'image_right' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'image_left' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'images' => ['nullable', 'array', 'max:4'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'public_summary' => ['required', 'string', 'min:10', 'max:3000'],
            'highlights' => ['nullable', 'string', 'max:3000'],
            'sizes' => ['nullable', 'array'],
            'sizes.*' => ['in:S,M,L,XL,XXL'],
            'material' => ['nullable', 'string', 'max:100'],
            'colors' => ['nullable', 'array'],
            'colors.*' => ['string', 'max:50'],
            'color' => ['nullable', 'string', 'max:255'],
            'sleeve_pattern' => ['nullable', 'string', 'max:100'],
            'fit_shape' => ['nullable', 'string', 'max:80'],
            'price' => ['required', 'numeric', 'min:1', 'max:9999999999'],
            'old_price' => ['nullable', 'numeric', 'min:1', 'max:9999999999'],
            'price_unit' => ['nullable', 'string', 'max:50'],
            'availability_status' => ['required', 'in:available,wholesale_ready,limited_stock,out_of_stock'],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:10000000'],
            'min_order_quantity' => ['nullable', 'string', 'max:80'],
            'delivery_days' => ['required', 'integer', 'min:1', 'max:30'],
            'return_days' => ['nullable', 'integer', 'in:0,4,5,6,7'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'seller_contact_name' => ['nullable', 'string', 'max:150'],
            'seller_phone' => ['nullable', 'string', 'max:30'],
            'seller_whatsapp' => ['nullable', 'string', 'max:30'],
            'seller_email' => ['nullable', 'email', 'max:150'],
            'exact_address' => ['nullable', 'string', 'max:1000'],
            'private_details' => ['nullable', 'string', 'max:5000'],
            'show_reviews' => ['nullable', 'boolean'],
            'rating_avg' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'reviews_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function resolveProductColor(array $data): ?string
    {
        $selected = array_values(array_filter(array_map('trim', $data['colors'] ?? [])));
        $customRaw = trim((string) ($data['color'] ?? ''));
        $customParts = $customRaw !== ''
            ? array_values(array_filter(array_map('trim', preg_split('/[,\/|]+/', $customRaw) ?: [])))
            : [];

        $merged = array_values(array_unique(array_merge($selected, $customParts)));

        return !empty($merged) ? mb_substr(implode(', ', $merged), 0, 255) : null;
    }
}
