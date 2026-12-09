<?php

namespace App\Http\Controllers;

use App\Mail\SellerApprovalMail;
use App\Models\BrandLogo;
use App\Models\Category;
use App\Models\HomeBanner;
use App\Models\InfoUnlock;
use App\Models\Order;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\Subcategory;
use App\Models\User;
use App\Support\PublicImageUploader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function dashboard(): View
    {
        $stats = [
            'categories' => Category::count(),
            'subcategories' => Subcategory::count(),
            'products' => Product::count(),
            'pending_products' => Product::where('status', 'pending')->count(),
            'users' => User::count(),
            'paid_unlocks' => InfoUnlock::where('payment_status', 'paid')->count(),
            'unlock_revenue' => (float) InfoUnlock::where('payment_status', 'paid')->sum('amount'),
            'orders' => Order::count(),
        ];

        $recentOrders = Order::with('product')
            ->latest()
            ->take(8)
            ->get();

        $pendingProducts = Product::with(['category', 'subcategory', 'user'])
            ->where('status', 'pending')
            ->latest()
            ->get();

        $pendingSellers = User::where('role', 'seller')
            ->where('seller_status', 'pending')
            ->latest()
            ->get();

        $stats['pending_sellers'] = $pendingSellers->count();

        $recentProducts = Product::with(['category', 'subcategory', 'user'])
            ->latest()
            ->take(8)
            ->get();

        $banners = HomeBanner::orderBy('slot')->get()->keyBy('slot');
        $brands = BrandLogo::orderBy('sort_order')->orderBy('name')->get();

        $seo = ['title' => 'Admin Control Panel | VardanShop', 'robots' => 'noindex,nofollow'];

        return view('admin.dashboard', compact('stats', 'recentOrders', 'pendingProducts', 'pendingSellers', 'recentProducts', 'banners', 'brands', 'seo'));
    }

    // --- Home Banners (4 Slots) & Brand Marquee ---
    public function banners(): View
    {
        $banners = HomeBanner::orderBy('slot')->get()->keyBy('slot');
        $brands = BrandLogo::orderBy('sort_order')->orderBy('name')->get();
        $seo = ['title' => 'Banners & Brand Logos | Admin | VardanShop', 'robots' => 'noindex,nofollow'];

        return view('admin.banners', compact('banners', 'brands', 'seo'));
    }

    public function storeBanners(Request $request): RedirectResponse
    {
        $request->validate([
            'banner_1' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'banner_2' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'banner_3' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'banner_4' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'title_1' => ['nullable', 'string', 'max:150'],
            'title_2' => ['nullable', 'string', 'max:150'],
            'title_3' => ['nullable', 'string', 'max:150'],
            'title_4' => ['nullable', 'string', 'max:150'],
            'link_1' => ['nullable', 'string', 'max:255'],
            'link_2' => ['nullable', 'string', 'max:255'],
            'link_3' => ['nullable', 'string', 'max:255'],
            'link_4' => ['nullable', 'string', 'max:255'],
        ]);

        foreach ([1, 2, 3, 4] as $slot) {
            $existing = HomeBanner::where('slot', $slot)->first();
            $imagePath = $existing?->image;

            if ($request->hasFile("banner_{$slot}")) {
                PublicImageUploader::deleteIfUploaded($imagePath, 'banners');
                $imagePath = PublicImageUploader::save($request->file("banner_{$slot}"), 'banners', "banner-{$slot}");
            }

            if ($imagePath) {
                HomeBanner::updateOrCreate(
                    ['slot' => $slot],
                    [
                        'title' => $request->input("title_{$slot}") ?: ($existing?->title ?? "Offer Banner {$slot}"),
                        'image' => $imagePath,
                        'link_url' => $request->input("link_{$slot}") ?: $existing?->link_url,
                        'is_active' => true,
                    ]
                );
            }
        }

        return back()->with('success', 'Hero slider banner images updated successfully!');
    }

    public function storeBrand(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $imagePath = PublicImageUploader::save($request->file('image'), 'brands');

        BrandLogo::create([
            'name' => $data['name'],
            'image' => $imagePath,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => true,
        ]);

        return back()->with('success', "Brand '{$data['name']}' added to home marquee!");
    }

    public function destroyBrand(BrandLogo $brandLogo): RedirectResponse
    {
        PublicImageUploader::deleteIfUploaded($brandLogo->image, 'brands');
        $brandLogo->delete();

        return back()->with('success', 'Brand logo removed.');
    }

    // --- Categories Management ---
    public function categories(): View
    {
        $categories = Category::withCount(['subcategories', 'products'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $seo = ['title' => 'Manage Categories | Admin | InfoBazaar', 'robots' => 'noindex,nofollow'];
        return view('admin.categories', compact('categories', 'seo'));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:50'],
            'badge_color' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:1000'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $slug = Str::slug($data['name']);
        if (Category::where('slug', $slug)->exists()) {
            $slug .= '-' . strtolower(Str::random(4));
        }

        Category::create([
            'name' => $data['name'],
            'slug' => $slug,
            'icon' => $data['icon'] ?? 'grid',
            'badge_color' => $data['badge_color'] ?? 'indigo',
            'description' => $data['description'] ?? null,
            'meta_title' => ($data['meta_title'] ?? null) ?: "{$data['name']} - InfoBazaar",
            'meta_description' => ($data['meta_description'] ?? null) ?: ($data['description'] ?? null),
            'meta_keywords' => $data['meta_keywords'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', "Category '{$data['name']}' created.");
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:50'],
            'badge_color' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:1000'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $category->update([
            'name' => $data['name'],
            'icon' => ($data['icon'] ?? null) ?: $category->icon,
            'badge_color' => ($data['badge_color'] ?? null) ?: $category->badge_color,
            'description' => $data['description'] ?? null,
            'meta_title' => $data['meta_title'] ?? null,
            'meta_description' => $data['meta_description'] ?? null,
            'meta_keywords' => $data['meta_keywords'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Category '{$category->name}' updated.");
    }

    public function destroyCategory(Category $category): RedirectResponse
    {
        if ($category->products()->exists()) {
            return back()->with('error', 'Cannot delete a category that still has products. Move or delete products first.');
        }
        $category->delete();
        return back()->with('success', 'Category deleted.');
    }

    // --- Subcategories Management ---
    public function subcategories(Request $request): View
    {
        $categories = Category::orderBy('sort_order')->orderBy('name')->get();
        $query = Subcategory::with('category')->withCount('products');

        if ($catId = $request->integer('category_id')) {
            $query->where('category_id', $catId);
        }

        $subcategories = $query->orderBy('category_id')->orderBy('sort_order')->orderBy('name')->get();
        $seo = ['title' => 'Manage Subcategories | Admin | InfoBazaar', 'robots' => 'noindex,nofollow'];

        return view('admin.subcategories', compact('categories', 'subcategories', 'seo'));
    }

    public function storeSubcategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:120'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'description' => ['nullable', 'string', 'max:1000'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $cat = Category::findOrFail($data['category_id']);
        $slug = Str::slug($cat->name . '-' . $data['name']);
        if (Subcategory::where('slug', $slug)->exists()) {
            $slug .= '-' . strtolower(Str::random(4));
        }

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = PublicImageUploader::save($request->file('image'), 'subcategories');
        }

        Subcategory::create([
            'category_id' => $cat->id,
            'name' => $data['name'],
            'slug' => $slug,
            'image' => $imagePath,
            'description' => $data['description'] ?? null,
            'meta_title' => ($data['meta_title'] ?? null) ?: "{$data['name']} - {$cat->name} | VardanShop",
            'meta_description' => ($data['meta_description'] ?? null) ?: ($data['description'] ?? null),
            'meta_keywords' => $data['meta_keywords'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', "Subcategory '{$data['name']}' added under {$cat->name}.");
    }

    public function updateSubcategory(Request $request, Subcategory $subcategory): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:120'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'description' => ['nullable', 'string', 'max:1000'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $imagePath = $subcategory->image;
        if ($request->hasFile('image')) {
            PublicImageUploader::deleteIfUploaded($imagePath, 'subcategories');
            $imagePath = PublicImageUploader::save($request->file('image'), 'subcategories');
        }

        $subcategory->update([
            'category_id' => $data['category_id'],
            'name' => $data['name'],
            'image' => $imagePath,
            'description' => $data['description'] ?? null,
            'meta_title' => $data['meta_title'] ?? null,
            'meta_description' => $data['meta_description'] ?? null,
            'meta_keywords' => $data['meta_keywords'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Subcategory '{$subcategory->name}' updated.");
    }

    public function destroySubcategory(Subcategory $subcategory): RedirectResponse
    {
        if ($subcategory->products()->exists()) {
            return back()->with('error', 'Cannot delete subcategory with existing products.');
        }
        PublicImageUploader::deleteIfUploaded($subcategory->image, 'subcategories');
        $subcategory->delete();
        return back()->with('success', 'Subcategory deleted.');
    }

    // --- Products Moderation & Pricing ---
    public function products(Request $request): View
    {
        $query = Product::with(['category', 'subcategory', 'user']);

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($catId = $request->integer('category_id')) {
            $query->where('category_id', $catId);
        }

        $products = $query->latest()->paginate(15)->withQueryString();
        $categories = Category::orderBy('name')->get();
        $seo = ['title' => 'Manage Products | Admin | InfoBazaar', 'robots' => 'noindex,nofollow'];

        return view('admin.products', compact('products', 'categories', 'seo'));
    }

    public function updateProductControl(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:approved,pending,rejected'],
            'info_unlock_price' => ['nullable', 'numeric', 'min:1', 'max:50000'],
            'is_featured' => ['nullable', 'boolean'],
            'availability_status' => ['required', 'in:available,wholesale_ready,limited_stock,out_of_stock'],
        ]);

        $product->update([
            'status' => $data['status'],
            'info_unlock_price' => $data['info_unlock_price'] ?? $product->info_unlock_price ?? 100,
            'is_featured' => $request->boolean('is_featured'),
            'availability_status' => $data['availability_status'],
            'is_available' => $data['availability_status'] !== 'out_of_stock',
        ]);

        return back()->with('success', "Updated product '{$product->title}'.");
    }

    // --- Dedicated Wholesalers Control (Super Admin Only) ---
    public function wholesalers(): View
    {
        $pendingSellers = User::where('role', 'seller')
            ->where('seller_status', 'pending')
            ->latest()
            ->get();

        $wholesalers = User::where('role', 'seller')
            ->withCount(['products'])
            ->latest()
            ->paginate(20);

        $seo = ['title' => 'Manage Sellers & Requests | Admin | VardanShop', 'robots' => 'noindex,nofollow'];
        return view('admin.wholesalers', compact('pendingSellers', 'wholesalers', 'seo'));
    }

    public function storeWholesaler(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:25', 'unique:users,phone'],
            'company_name' => ['required', 'string', 'max:150'],
            'gst_number' => ['nullable', 'string', 'max:25'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'pincode' => ['required', 'string', 'max:15'],
            'password' => ['required', 'string', Password::min(8)],
        ]);

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'company_name' => $data['company_name'],
            'gst_number' => !empty($data['gst_number']) ? strtoupper(trim($data['gst_number'])) : null,
            'address' => $data['address'],
            'city' => $data['city'],
            'district' => $data['district'],
            'pincode' => $data['pincode'],
            'role' => 'seller',
            'seller_status' => 'approved',
            'password' => Hash::make($data['password']),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        return back()->with('success', "Seller '{$data['name']}' created! Share ID ({$data['email']}) & Password with them to log in at /login.");
    }

    public function approveSeller(User $user): RedirectResponse
    {
        if ($user->role !== 'seller') {
            abort(404);
        }

        $user->update([
            'is_active' => true,
            'seller_status' => 'approved',
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);

        $this->sendSellerStatusMail($user, 'approved');

        return back()->with('success', "Seller '{$user->name}' approved! Confirmation email sent to {$user->email}.");
    }

    public function rejectSeller(User $user): RedirectResponse
    {
        if ($user->role !== 'seller') {
            abort(404);
        }

        $user->update([
            'is_active' => false,
            'seller_status' => 'rejected',
        ]);

        $this->sendSellerStatusMail($user, 'rejected');

        return back()->with('success', "Seller request for '{$user->name}' marked as rejected.");
    }

    public function updateWholesaler(Request $request, User $user): RedirectResponse
    {
        if ($user->role !== 'seller') {
            abort(404);
        }

        $data = $request->validate([
            'new_password' => ['nullable', 'string', Password::min(8)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $activate = $request->boolean('is_active');
        $wasPending = $user->seller_status === 'pending';

        $updates = ['is_active' => $activate];
        if ($activate) {
            $updates['seller_status'] = 'approved';
            $updates['email_verified_at'] = $user->email_verified_at ?? now();
        }
        if (!empty($data['new_password'])) {
            $updates['password'] = Hash::make($data['new_password']);
        }

        $user->update($updates);

        if ($activate && $wasPending) {
            $this->sendSellerStatusMail($user, 'approved');
        }

        return back()->with('success', "Seller '{$user->name}' updated.");
    }

    private function sendSellerStatusMail(User $seller, string $status): void
    {
        if (!$seller->email) {
            return;
        }
        try {
            Mail::to($seller->email)->send(new SellerApprovalMail($seller, $status));
        } catch (\Throwable $e) {
            Log::warning('Failed to send seller approval email', [
                'user_id' => $seller->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // --- Users & Wholesalers Control (Super Admin Only) ---
    public function users(): View
    {
        $users = User::withCount(['products', 'infoUnlocks', 'orders'])->latest()->paginate(20);
        $seo = ['title' => 'Manage Users & Wholesalers | Admin | InfoBazaar', 'robots' => 'noindex,nofollow'];
        return view('admin.users', compact('users', 'seo'));
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:25'],
            'company_name' => ['nullable', 'string', 'max:150'],
            'gst_number' => ['nullable', 'string', 'max:25'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:15'],
            'role' => ['required', 'in:seller,consumer,admin'],
            'password' => ['required', 'string', Password::min(8)],
        ]);

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'company_name' => $data['company_name'] ?? null,
            'gst_number' => !empty($data['gst_number']) ? strtoupper(trim($data['gst_number'])) : null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'district' => $data['district'] ?? null,
            'pincode' => $data['pincode'] ?? null,
            'role' => $data['role'],
            'seller_status' => $data['role'] === 'seller' ? 'approved' : null,
            'password' => Hash::make($data['password']),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $label = $data['role'] === 'seller' ? 'Wholesaler' : ($data['role'] === 'admin' ? 'Super Admin' : 'User');
        return back()->with('success', "{$label} '{$data['name']}' created successfully.");
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', 'in:admin,seller,consumer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($user->id === $request->user()->id && (!$request->boolean('is_active') || $data['role'] !== 'admin')) {
            return back()->with('error', 'You cannot demote or deactivate your own admin session.');
        }

        $user->update([
            'role' => $data['role'],
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Updated user {$user->name}.");
    }

    // --- Unlocks & Orders ---
    public function unlocks(): View
    {
        $unlocks = InfoUnlock::with(['product', 'user'])->latest()->paginate(20);
        $seo = ['title' => 'Info Unlock Payments | Admin | InfoBazaar', 'robots' => 'noindex,nofollow'];
        return view('admin.unlocks', compact('unlocks', 'seo'));
    }

    public function orders(): View
    {
        $orders = Order::with(['product', 'user'])->latest()->paginate(20);
        $seo = ['title' => 'Buy Orders | Admin | InfoBazaar', 'robots' => 'noindex,nofollow'];
        return view('admin.orders', compact('orders', 'seo'));
    }

    public function updateOrderStatus(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'order_status' => ['required', 'in:pending,confirmed,dispatched,delivered,completed,cancelled'],
            'payment_status' => ['required', 'in:pending,paid'],
        ]);

        if (in_array($data['order_status'], ['delivered', 'completed'], true) && !$order->delivered_at) {
            $data['delivered_at'] = now();
        }

        $order->update($data);
        return back()->with('success', "Order {$order->order_number} updated.");
    }

    // --- Site & Payment Settings ---
    public function settings(): View
    {
        $settings = SiteSetting::pluck('value', 'key')->toArray();
        $seo = ['title' => 'Platform Settings | Admin | InfoBazaar', 'robots' => 'noindex,nofollow'];
        return view('admin.settings', compact('settings', 'seo'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:100'],
            'site_tagline' => ['required', 'string', 'max:200'],
            'default_unlock_price' => ['required', 'numeric', 'min:1', 'max:50000'],
            'payment_mode' => ['required', 'in:demo,razorpay'],
            'razorpay_key' => ['nullable', 'string', 'max:150'],
            'razorpay_secret' => ['nullable', 'string', 'max:150'],
            'auto_approve_listings' => ['required', 'in:0,1'],
            'default_meta_title' => ['required', 'string', 'max:160'],
            'default_meta_description' => ['required', 'string', 'max:300'],
            'default_meta_keywords' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['required', 'email', 'max:150'],
            'contact_phone' => ['required', 'string', 'max:30'],
        ]);

        foreach ($data as $key => $value) {
            $group = match (true) {
                in_array($key, ['default_unlock_price', 'payment_mode', 'razorpay_key', 'razorpay_secret'], true) => 'payment',
                str_starts_with($key, 'default_meta_') => 'seo',
                $key === 'auto_approve_listings' => 'moderation',
                default => 'general',
            };
            SiteSetting::setValue($key, (string) ($value ?? ''), $group);
        }

        return back()->with('success', 'Platform settings saved successfully.');
    }
}
