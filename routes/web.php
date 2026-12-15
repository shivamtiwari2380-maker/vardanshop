<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BuyController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MoreInfoController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductReviewController;
use App\Http\Controllers\SellerListingController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;

// Public Storefront & Category/Subcategory Discovery
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/catalog', [HomeController::class, 'catalog'])->name('catalog.index');
Route::get('/category/{category:slug}', [HomeController::class, 'category'])->name('category.show');
Route::get('/api/categories/{category:slug}/subcategories', [HomeController::class, 'subcategoriesJson'])->name('api.category.subcategories');
Route::get('/products/{product:slug}', [ProductController::class, 'show'])->name('products.show');

// Safe Uploaded Media Serving
Route::get('/media/{path}', [MediaController::class, 'show'])->where('path', '.*')->name('media.show');

// Shopping Cart (Guests + Logged-in Users)
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/add/{product:slug}', [CartController::class, 'add'])->name('cart.add');
Route::patch('/cart/update/{cartItem}', [CartController::class, 'update'])->name('cart.update');
Route::delete('/cart/remove/{cartItem}', [CartController::class, 'remove'])->name('cart.remove');

// Combined Cart Checkout ("Place Order" for all saved cart items together)
Route::middleware('auth')->group(function () {
    Route::get('/cart/checkout', [CartController::class, 'checkout'])->name('cart.checkout');
    Route::post('/cart/checkout', [CartController::class, 'placeOrder'])
        ->middleware('throttle:15,1')
        ->name('cart.placeOrder');
    Route::get('/cart/orders/success', [CartController::class, 'checkoutSuccess'])->name('cart.checkout.success');
});

// Wishlist (Guests + Logged-in Users)
Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist.index');
Route::post('/wishlist/toggle/{product:slug}', [WishlistController::class, 'toggle'])->name('wishlist.toggle');

// Product Reviews (Buyers submit, Seller/Admin moderate)
Route::middleware('auth')->group(function () {
    Route::post('/products/{product:slug}/reviews', [ProductReviewController::class, 'store'])->name('reviews.store');
    Route::post('/reviews/{review}/toggle', [ProductReviewController::class, 'toggleVisibility'])->name('reviews.toggle');
});

// More Information -> Pre-Payment Buyer Info -> Payment Gateway -> Unlock (used on Real Estate / Info listings)
Route::get('/products/{product:slug}/more-information', [MoreInfoController::class, 'start'])->name('more-info.start');
Route::post('/products/{product:slug}/more-information', [MoreInfoController::class, 'initiatePayment'])
    ->middleware('throttle:20,1')
    ->name('more-info.initiate');
Route::get('/payments/checkout/{unlock:transaction_ref}', [MoreInfoController::class, 'checkout'])->name('payments.checkout');
Route::post('/payments/verify/{unlock:transaction_ref}', [MoreInfoController::class, 'verifyPayment'])
    ->middleware('throttle:20,1')
    ->name('payments.verify');

// Buy Product Flow & Order Cancellation (Auth + CSRF protected)
Route::middleware('auth')->group(function () {
    Route::get('/products/{product:slug}/buy', [BuyController::class, 'show'])->name('buy.show');
    Route::post('/products/{product:slug}/buy', [BuyController::class, 'store'])
        ->middleware('throttle:15,1')
        ->name('buy.store');
    Route::post('/orders/{order:order_number}/cancel', [BuyController::class, 'cancel'])->name('orders.cancel');
    Route::get('/seller/orders/{order:order_number}', [BuyController::class, 'sellerOrderPreview'])->name('seller.orders.preview');
    Route::post('/seller/orders/{order:order_number}/status', [BuyController::class, 'updateOrderStatus'])->name('seller.orders.status');
});
Route::get('/orders/{order:order_number}', [BuyController::class, 'receipt'])->name('orders.receipt');

// Authentication, OTP Verification & Forgot Password
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1');
    Route::redirect('/wholesaler/login', '/login')->name('wholesaler.login');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');

    Route::get('/verify-otp', [AuthController::class, 'showOtpForm'])->name('otp.show');
    Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1')->name('otp.verify');
    Route::post('/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:5,1')->name('otp.resend');

    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.forgot');
    Route::post('/forgot-password', [AuthController::class, 'sendResetOtp'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password', [AuthController::class, 'showResetPassword'])->name('password.reset.form');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1')->name('password.update');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Public Become a Seller Request Form (Requires Super Admin Approval before Login)
Route::get('/become-a-seller', [AuthController::class, 'showSellerRegister'])->name('seller.register');
Route::post('/become-a-seller', [AuthController::class, 'registerSeller'])
    ->middleware('throttle:10,1')
    ->name('seller.register.store');

// User & Wholesaler Dashboard (Profile, Orders, Address + Seller Listings)
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [SellerListingController::class, 'index'])->name('seller.dashboard');
    Route::put('/dashboard/profile', [SellerListingController::class, 'updateProfile'])->name('account.profile.update');
    Route::put('/dashboard/address', [SellerListingController::class, 'updateAddress'])->name('account.address.update');
});

// Product Listing Management (Verified Wholesalers & Super Admin Only)
Route::middleware(['auth', 'seller_or_admin'])->group(function () {
    Route::get('/listings/create', [SellerListingController::class, 'create'])->name('seller.listings.create');
    Route::post('/listings', [SellerListingController::class, 'store'])->name('seller.listings.store');
    Route::get('/listings/{product:slug}/edit', [SellerListingController::class, 'edit'])->name('seller.listings.edit');
    Route::put('/listings/{product:slug}', [SellerListingController::class, 'update'])->name('seller.listings.update');
    Route::delete('/listings/{product:slug}', [SellerListingController::class, 'destroy'])->name('seller.listings.destroy');
});

// Admin Control Panel
Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');

    Route::get('/banners', [AdminController::class, 'banners'])->name('banners');
    Route::post('/banners', [AdminController::class, 'storeBanners'])->name('banners.store');
    Route::post('/brands', [AdminController::class, 'storeBrand'])->name('brands.store');
    Route::delete('/brands/{brandLogo}', [AdminController::class, 'destroyBrand'])->name('brands.destroy');

    Route::get('/categories', [AdminController::class, 'categories'])->name('categories');
    Route::post('/categories', [AdminController::class, 'storeCategory'])->name('categories.store');
    Route::put('/categories/{category}', [AdminController::class, 'updateCategory'])->name('categories.update');
    Route::delete('/categories/{category}', [AdminController::class, 'destroyCategory'])->name('categories.destroy');

    Route::get('/subcategories', [AdminController::class, 'subcategories'])->name('subcategories');
    Route::post('/subcategories', [AdminController::class, 'storeSubcategory'])->name('subcategories.store');
    Route::put('/subcategories/{subcategory}', [AdminController::class, 'updateSubcategory'])->name('subcategories.update');
    Route::delete('/subcategories/{subcategory}', [AdminController::class, 'destroySubcategory'])->name('subcategories.destroy');

    Route::get('/products', [AdminController::class, 'products'])->name('products');
    Route::put('/products/{product}/control', [AdminController::class, 'updateProductControl'])->name('products.control');

    Route::get('/wholesalers', [AdminController::class, 'wholesalers'])->name('wholesalers');
    Route::post('/wholesalers', [AdminController::class, 'storeWholesaler'])->name('wholesalers.store');
    Route::put('/wholesalers/{user}', [AdminController::class, 'updateWholesaler'])->name('wholesalers.update');
    Route::post('/wholesalers/{user}/approve', [AdminController::class, 'approveSeller'])->name('wholesalers.approve');
    Route::post('/wholesalers/{user}/reject', [AdminController::class, 'rejectSeller'])->name('wholesalers.reject');

    Route::get('/users', [AdminController::class, 'users'])->name('users');
    Route::post('/users', [AdminController::class, 'storeUser'])->name('users.store');
    Route::put('/users/{user}', [AdminController::class, 'updateUser'])->name('users.update');

    Route::get('/unlocks', [AdminController::class, 'unlocks'])->name('unlocks');
    Route::get('/orders', [AdminController::class, 'orders'])->name('orders');
    Route::put('/orders/{order}', [AdminController::class, 'updateOrderStatus'])->name('orders.update');

    Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
    Route::put('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');
});

// Razorpay Payment Flow (Auth + CSRF + Rate Limiting)
Route::middleware(['auth'])->group(function () {
    Route::post('/payment/create-cart-order', [PaymentController::class, 'createCartOrder'])
        ->middleware('throttle:10,1')
        ->name('payment.createCartOrder');
    Route::post('/payment/create-order/{product:slug}', [PaymentController::class, 'createOrder'])
        ->middleware('throttle:10,1')
        ->name('payment.createOrder');
    Route::post('/payment/verify', [PaymentController::class, 'verify'])
        ->middleware('throttle:15,1')
        ->name('payment.verify');
    Route::post('/payment/pending', [PaymentController::class, 'markPending'])
        ->middleware('throttle:15,1')
        ->name('payment.markPending');
    Route::post('/payment/failed', [PaymentController::class, 'markFailed'])
        ->middleware('throttle:15,1')
        ->name('payment.markFailed');

    Route::get('/payment/success', [PaymentController::class, 'success'])->name('payment.success');
    Route::get('/payment/pending', [PaymentController::class, 'pending'])->name('payment.pending');
    Route::get('/payment/failed', [PaymentController::class, 'failed'])->name('payment.failed');
});

// Razorpay Webhook (HMAC verified, CSRF-exempt, Rate Limited)
Route::post('/razorpay/webhook', [PaymentController::class, 'webhook'])
    ->middleware('throttle:60,1')
    ->name('razorpay.webhook');



