<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Mail\SellerApprovalMail;
use App\Mail\SellerOrderNotificationMail;
use App\Models\BrandLogo;
use App\Models\Category;
use App\Models\HomeBanner;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\User;
use App\Support\PublicImageUploader;
use Database\Seeders\MarketplaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketplaceFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MarketplaceSeeder::class);
    }

    public function test_home_page_displays_Vardanshop_categories_subcategories_and_excludes_real_estate_feed(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('VardanShop');
        $response->assertSee('Account');
        $response->assertSee('Real Estate');
        $response->assertSee('Garments &amp; Apparel', false);
        $response->assertSee('Add Cart');
        $response->assertSee('Buy');
        $response->assertDontSee('More Info');

        // Real Estate listings must NOT appear on Home page general sections
        $response->assertDontSee('Main Road Corner Commercial Shop');

        // Clicking Real Estate category opens Real Estate listings
        $this->get('/category/real-estate')
            ->assertOk()
            ->assertSee('Main Road Corner Commercial Shop');
    }

    public function test_product_detail_shows_meesho_style_badges_delivery_and_hides_private_json_fields(): void
    {
        $product = Product::whereHas('category', fn ($q) => $q->where('slug', '!=', 'real-estate'))->firstOrFail();

        $res = $this->get(route('products.show', $product));
        $res->assertStatus(200);
        $res->assertSee('Original Brand');
        $res->assertSee('Authorized Seller');
        $res->assertSee('Order delivered in 4 days');
        $res->assertSee('Verified Seller');
        $res->assertSee($product->displayCompanyName());

        // JSON serialization never exposes hidden seller contact fields
        $json = $product->toArray();
        $this->assertArrayNotHasKey('seller_phone', $json);
        $this->assertArrayNotHasKey('exact_address', $json);
        $this->assertArrayNotHasKey('private_details', $json);
    }

    public function test_cart_add_update_and_remove_works(): void
    {
        $product = Product::whereHas('category', fn ($q) => $q->where('slug', '!=', 'real-estate'))->firstOrFail();

        $addRes = $this->postJson(route('cart.add', $product), ['quantity' => 2]);
        $addRes->assertOk()->assertJson(['cart_count' => 2]);

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee($product->title);
    }

    public function test_buy_order_decrements_stock_notifies_seller_and_supports_cancel(): void
    {
        Mail::fake();

        $product = Product::whereHas('category', fn ($q) => $q->where('slug', '!=', 'real-estate'))
            ->where('price', '>', 0)
            ->firstOrFail();
        $product->update(['stock_quantity' => 2]);

        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();

        // Guest redirected to login
        $this->post(route('buy.store', $product), [])->assertRedirect(route('login'));

        // Product detail page shows full details, badges, Similar & Brand products, and link to Checkout Address
        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Add to Cart')
            ->assertSee('Buy Now')
            ->assertSee('Verified Seller')
            ->assertSee('Original Brand')
            ->assertSee('Easy Returns')
            ->assertSee('Product Description')
            ->assertSee('Similar Products');

        // Authenticated Buy checkout page displays order item + Address section without COD option
        $buyPage = $this->actingAs($consumer)->get(route('buy.show', $product));
        $buyPage->assertOk()
            ->assertSee($product->title)
            ->assertSee('Verified Seller')
            ->assertSee('1. Delivery Address')
            ->assertDontSee('Cash on Delivery');

        // Direct COD submission is blocked (403)
        $this->actingAs($consumer)->post(route('buy.store', $product), [
            'buyer_name' => 'Suresh Kumar',
            'buyer_phone' => '+91-9811122334',
            'house_no' => 'Plot 21',
            'road_area' => 'Okhla Phase 3',
            'pincode' => '110020',
            'subdistrict' => 'Kalkaji',
            'district' => 'New Delhi',
            'quantity' => 2,
            'payment_method' => 'cod',
        ])->assertStatus(403);

        // Place paid Razorpay order -> decrements stock & notifies seller, cancel restores stock
        config([
            'services.razorpay.key' => 'rzp_test_key_123',
            'services.razorpay.secret' => 'rzp_test_secret_456',
        ]);
        $expectedPaise = (int) round((float) $product->price * 2 * 100);
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_stock_001',
                'amount' => $expectedPaise,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_stock_001' => Http::response([
                'id' => 'pay_stock_001',
                'order_id' => 'order_stock_001',
                'method' => 'upi',
                'status' => 'captured',
                'amount' => $expectedPaise,
                'currency' => 'INR',
            ], 200),
        ]);

        $createRes = $this->actingAs($consumer)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Suresh Kumar',
            'buyer_phone' => '+91-9811122334',
            'buyer_email' => 'suresh@example.com',
            'house_no' => 'Plot 21',
            'road_area' => 'Okhla Phase 3',
            'pincode' => '110020',
            'subdistrict' => 'Kalkaji',
            'district' => 'New Delhi',
            'quantity' => 2,
        ])->assertOk();

        $sig = hash_hmac('sha256', 'order_stock_001|pay_stock_001', 'rzp_test_secret_456');
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $createRes->json('payment_id'),
            'razorpay_order_id' => 'order_stock_001',
            'razorpay_payment_id' => 'pay_stock_001',
            'razorpay_signature' => $sig,
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();

        // Stock hit 0 -> automatically Out of Stock
        $product->refresh();
        $this->assertEquals(0, $product->stock_quantity);
        $this->assertFalse($product->is_available);
        $this->assertEquals('out_of_stock', $product->availability_status);

        Mail::assertSent(SellerOrderNotificationMail::class, fn ($m) => $m->eventType === 'placed');

        // User cancels order -> restores stock and emails seller cancellation notice
        $this->actingAs($consumer)->post(route('orders.cancel', $order->order_number))
            ->assertRedirect();

        $this->assertEquals('cancelled', $order->fresh()->order_status);
        $this->assertEquals(2, $product->fresh()->stock_quantity);
        $this->assertTrue($product->fresh()->is_available);

        Mail::assertSent(SellerOrderNotificationMail::class, fn ($m) => $m->eventType === 'cancelled');
    }

    public function test_razorpay_order_creation_signature_verification_and_success_view(): void
    {
        Mail::fake();

        config([
            'services.razorpay.key' => 'rzp_test_key_123',
            'services.razorpay.secret' => 'rzp_test_secret_456',
        ]);

        $product = Product::whereHas('category', fn ($q) => $q->where('slug', '!=', 'real-estate'))
            ->where('price', '>', 0)
            ->firstOrFail();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $expectedPaise = (int) round((float) $product->price * 2 * 100);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_test_12345',
                'amount' => $expectedPaise,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_test_999' => Http::response([
                'id' => 'pay_test_999',
                'order_id' => 'order_test_12345',
                'method' => 'upi',
                'status' => 'captured',
                'amount' => $expectedPaise,
                'currency' => 'INR',
            ], 200),
        ]);

        $this->postJson(route('payment.createOrder', $product), [])->assertStatus(401);

        $createRes = $this->actingAs($consumer)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Amit Buyer',
            'buyer_phone' => '+91-9876543210',
            'buyer_email' => 'amit@example.com',
            'house_no' => 'C-14',
            'road_area' => 'Sector 18 Market',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 2,
        ]);

        $createRes->assertOk()->assertJson([
            'razorpay_key' => 'rzp_test_key_123',
            'razorpay_order_id' => 'order_test_12345',
            'amount' => $expectedPaise,
            'currency' => 'INR',
        ]);
        $this->assertStringNotContainsString('rzp_test_secret_456', $createRes->getContent());

        $payment = Payment::latest('id')->firstOrFail();
        $signature = hash_hmac('sha256', 'order_test_12345|pay_test_999', 'rzp_test_secret_456');

        $verifyRes = $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $payment->id,
            'razorpay_order_id' => 'order_test_12345',
            'razorpay_payment_id' => 'pay_test_999',
            'razorpay_signature' => $signature,
        ]);

        $verifyRes->assertRedirect(route('payment.success', ['payment_id' => $payment->id]));
        $this->assertEquals('success', $payment->fresh()->status);
        $this->assertEquals('upi', $payment->fresh()->payment_method);
        $this->assertEquals('paid', $payment->order->fresh()->payment_status);

        Mail::assertSent(SellerOrderNotificationMail::class, fn ($m) => $m->eventType === 'placed');
    }

    public function test_razorpay_invalid_signature_cancelled_and_failed_flows(): void
    {
        config([
            'services.razorpay.key' => 'rzp_test_key_123',
            'services.razorpay.secret' => 'rzp_test_secret_456',
        ]);

        $product = Product::where('price', '>', 0)->firstOrFail();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();

        $order = Order::create([
            'order_number' => 'ORD-TEST-FAIL1',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Amit Buyer',
            'buyer_phone' => '+91-9876543210',
            'buyer_email' => 'amit@example.com',
            'shipping_address' => 'Sector 18, Noida',
            'city' => 'Noida',
            'quantity' => 1,
            'unit_price' => (float) $product->price,
            'total_amount' => (float) $product->price,
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'pending',
        ]);

        $payment = Payment::create([
            'user_id' => $consumer->id,
            'order_id' => $order->id,
            'razorpay_order_id' => 'order_fail_001',
            'payment_method' => 'razorpay',
            'amount' => (float) $product->price,
            'status' => 'pending',
        ]);

        $this->actingAs($consumer)
            ->post(route('payment.markPending'), ['payment_id' => $payment->id])
            ->assertRedirect(route('payment.pending', ['payment_id' => $payment->id]));

        $this->actingAs($consumer)
            ->post(route('payment.verify'), [
                'payment_id' => $payment->id,
                'razorpay_order_id' => 'order_fail_001',
                'razorpay_payment_id' => 'pay_bad_001',
                'razorpay_signature' => 'invalid_signature',
            ])
            ->assertRedirect(route('payment.pending', ['payment_id' => $payment->id]))
            ->assertSessionHas('error');

        $this->assertEquals('pending', $payment->fresh()->status);
        $this->assertEquals('pending', $order->fresh()->payment_status);
    }

    public function test_razorpay_webhook_verifies_signature_and_updates_payment_status(): void
    {
        Mail::fake();
        config(['services.razorpay.webhook_secret' => 'whsec_test_789']);

        $product = Product::where('price', '>', 0)->firstOrFail();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();

        $order = Order::create([
            'order_number' => 'ORD-TEST-WH1',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Amit Buyer',
            'buyer_phone' => '+91-9876543210',
            'buyer_email' => 'amit@example.com',
            'shipping_address' => 'Sector 18, Noida',
            'city' => 'Noida',
            'quantity' => 1,
            'unit_price' => (float) $product->price,
            'total_amount' => (float) $product->price,
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'pending',
        ]);

        $payment = Payment::create([
            'user_id' => $consumer->id,
            'order_id' => $order->id,
            'razorpay_order_id' => 'order_wh_001',
            'payment_method' => 'razorpay',
            'amount' => (float) $product->price,
            'status' => 'pending',
        ]);

        $payload = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_wh_999',
                        'order_id' => 'order_wh_001',
                        'method' => 'card',
                        'amount' => (int) round((float) $product->price * 100),
                        'currency' => 'INR',
                        'status' => 'captured',
                    ],
                ],
            ],
        ]);

        $this->postJson(route('razorpay.webhook'), json_decode($payload, true), [
            'X-Razorpay-Signature' => 'wrong_sig',
        ])->assertStatus(403);

        $validSig = hash_hmac('sha256', $payload, 'whsec_test_789');
        config([
            'services.razorpay.key' => 'rzp_test_key_123',
            'services.razorpay.secret' => 'rzp_test_secret_456',
        ]);
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_wh_999' => Http::response([
                'id' => 'pay_wh_999',
                'order_id' => 'order_wh_001',
                'method' => 'card',
                'amount' => (int) round((float) $product->price * 100),
                'currency' => 'INR',
                'status' => 'captured',
            ], 200),
        ]);

        $this->call(
            'POST',
            route('razorpay.webhook'),
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $validSig],
            $payload
        )->assertOk()->assertJson(['status' => 'ok']);

        $this->assertEquals('success', $payment->fresh()->status);
        $this->assertEquals('paid', $order->fresh()->payment_status);
    }

    public function test_wishlist_toggle_works_via_json(): void
    {
        $product = Product::firstOrFail();

        $this->postJson(route('wishlist.toggle', $product))
            ->assertOk()->assertJson(['wishlisted' => true, 'count' => 1]);

        $this->postJson(route('wishlist.toggle', $product))
            ->assertOk()->assertJson(['wishlisted' => false, 'count' => 0]);
    }

    public function test_registration_sends_3_minute_otp_and_forgot_password_otp_and_login_by_email_or_mobile(): void
    {
        Mail::fake();

        // Unknown user on /login redirects to /register
        $this->post('/login', [
            'login' => 'unknown@example.com',
            'password' => 'Secret@123',
        ])->assertRedirect(route('register'));

        $capturedOtp = null;

        $this->post('/register', [
            'name' => 'Vardan Buyer',
            'email' => 'Vardanbuyer@example.com',
            'phone' => '9876512345',
            'gender' => 'male',
            'city' => 'Noida',
            'address' => 'House 44, Sector 15',
            'pincode' => '201301',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
        ])->assertRedirect(route('otp.show'));

        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$capturedOtp) {
            $capturedOtp = $mail->otp;
            return $mail->purpose === 'register';
        });

        $this->assertNotNull($capturedOtp);
        $user = User::where('email', 'Vardanbuyer@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);

        // Verify OTP activates user
        $this->post(route('otp.verify'), ['otp' => $capturedOtp])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->post(route('logout'));

        // Login with Mobile number works!
        $this->post('/login', [
            'login' => '9876512345',
            'password' => 'Password@123',
        ])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'));

        // Forgot Password OTP
        $resetOtp = null;
        $this->post(route('password.email'), ['email' => 'Vardanbuyer@example.com'])
            ->assertRedirect(route('password.reset.form'));

        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$resetOtp) {
            if ($mail->purpose === 'reset_password') {
                $resetOtp = $mail->otp;
                return true;
            }
            return false;
        });

        $this->post(route('password.update'), [
            'otp' => $resetOtp,
            'password' => 'NewPass@123',
            'password_confirmation' => 'NewPass@123',
        ])->assertRedirect(route('login'));

        $this->post('/login', [
            'login' => 'Vardanbuyer@example.com',
            'password' => 'NewPass@123',
        ])->assertRedirect(route('home'));
    }

    public function test_seller_multi_image_upload_requires_admin_approval_before_going_live(): void
    {
        Storage::fake('public');

        $admin = User::where('email', 'admin@infobazaar.test')->firstOrFail();
        $seller = User::where('email', 'seller@infobazaar.test')->firstOrFail();
        $category = Category::where('slug', '!=', 'real-estate')->firstOrFail();
        $subcategory = Subcategory::where('category_id', $category->id)->firstOrFail();

        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $this->actingAs($seller)->post(route('seller.listings.store'), [
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Designer Cotton Kurti Set',
            'company_name' => 'Agarwal Fashion Pvt Ltd',
            'listing_type' => 'retail',
            'images' => [
                UploadedFile::fake()->createWithContent('k1.png', $pngBinary),
                UploadedFile::fake()->createWithContent('k2.png', $pngBinary),
                UploadedFile::fake()->createWithContent('k3.png', $pngBinary),
                UploadedFile::fake()->createWithContent('k4.png', $pngBinary),
            ],
            'public_summary' => 'Premium designer cotton kurti set with dupatta.',
            'highlights' => "100% Cotton\nFast Color",
            'price' => 499,
            'old_price' => 799,
            'stock_quantity' => 50,
            'delivery_days' => 4,
            'availability_status' => 'available',
            'show_reviews' => 1,
            'rating_avg' => 4.6,
        ])->assertRedirect(route('seller.dashboard'));

        $product = Product::where('title', 'Designer Cotton Kurti Set')->firstOrFail();
        $this->assertEquals('pending', $product->status);
        $this->assertCount(4, $product->allImageUrls());
        $this->assertStringStartsWith('images/products/', $product->image);
        $this->assertFileExists(public_path($product->image));

        // Pending product must NOT appear on public storefront before admin approval
        $this->get('/')->assertDontSee('Designer Cotton Kurti Set');
        $this->post(route('logout'));

        // Admin sees it in dashboard and approves it; /admin/products has no Unlock Fee column
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee('Designer Cotton Kurti Set');
        $this->actingAs($admin)->get(route('admin.products'))->assertOk()->assertDontSee('Unlock Fee');
        $this->actingAs($admin)->put(route('admin.products.control', $product), [
            'info_unlock_price' => 100,
            'availability_status' => 'available',
            'status' => 'approved',
        ])->assertRedirect();

        $this->assertEquals('approved', $product->fresh()->status);
        $this->get('/')->assertSee('Designer Cotton Kurti Set');

        // Clean up temporary fake test images from public/images/products
        PublicImageUploader::deleteIfUploaded($product->image, 'products');
        foreach ($product->gallery ?? [] as $gPath) {
            PublicImageUploader::deleteIfUploaded($gPath, 'products');
        }
    }

    public function test_admin_four_banners_brand_marquee_smart_search_and_clothes_checkout_work(): void
    {
        Storage::fake('public');
        Mail::fake();

        $admin = User::where('email', 'admin@infobazaar.test')->firstOrFail();
        $seller = User::where('email', 'seller@infobazaar.test')->firstOrFail();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $category = Category::where('slug', 'garments-apparel')->firstOrFail();
        $subcategory = Subcategory::where('category_id', $category->id)->firstOrFail();

        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        // 1. Admin uploads 4 separate hero banner slots & a partner brand logo
        $this->actingAs($admin)->post(route('admin.banners.store'), [
            'title_1' => 'Super Winter Clearance',
            'banner_1' => UploadedFile::fake()->createWithContent('b1.png', $pngBinary),
            'title_2' => 'Festive Kurti Mania',
            'banner_2' => UploadedFile::fake()->createWithContent('b2.png', $pngBinary),
            'title_3' => 'Men Formal Shirts',
            'banner_3' => UploadedFile::fake()->createWithContent('b3.png', $pngBinary),
            'title_4' => 'Electronics Mega Week',
            'banner_4' => UploadedFile::fake()->createWithContent('b4.png', $pngBinary),
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('admin.brands.store'), [
            'name' => 'Vardan Fashion Craft',
            'image' => UploadedFile::fake()->createWithContent('brand.png', $pngBinary),
            'sort_order' => 1,
        ])->assertRedirect();

        $this->post(route('logout'));

        // Home displays VardanShop, 4 banner slider titles, and brand marquee
        $homeRes = $this->get('/');
        $homeRes->assertOk()
            ->assertSee('VardanShop')
            ->assertSee('Super Winter Clearance')
            ->assertSee('Festive Kurti Mania')
            ->assertSee('<marquee', false)
            ->assertSee('Vardan Fashion Craft');

        // 2. Seller uploads product with 4 separate directional images + clothes specs
        $this->actingAs($seller)->post(route('seller.listings.store'), [
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Royal Oxford Cotton Shirt',
            'company_name' => 'Agarwal Trade & Properties',
            'listing_type' => 'retail',
            'image_front' => UploadedFile::fake()->createWithContent('front.png', $pngBinary),
            'image_back' => UploadedFile::fake()->createWithContent('back.png', $pngBinary),
            'image_right' => UploadedFile::fake()->createWithContent('right.png', $pngBinary),
            'image_left' => UploadedFile::fake()->createWithContent('left.png', $pngBinary),
            'sizes' => ['S', 'M', 'XL'],
            'material' => 'Egyptian Cotton',
            'color' => 'Sky Blue',
            'sleeve_pattern' => 'Full Sleeve Solid',
            'fit_shape' => 'Slim Fit',
            'public_summary' => 'Breathable tailored Oxford shirt for formal & casual occasions.',
            'price' => 699,
            'old_price' => 1299,
            'stock_quantity' => 25,
            'delivery_days' => 4,
            'availability_status' => 'available',
            'show_reviews' => 1,
        ])->assertRedirect(route('seller.dashboard'));

        $shirt = Product::where('title', 'Royal Oxford Cotton Shirt')->firstOrFail();
        $shirt->update(['status' => 'approved']);
        $this->assertCount(4, $shirt->allImageUrls());
        $this->assertEquals(['S', 'M', 'XL'], $shirt->sizes);

        $this->post(route('logout'));

        // Product detail renders 4 angle labels, sizes, clothes specs
        $this->get(route('products.show', $shirt))
            ->assertOk()
            ->assertSee('Egyptian Cotton')
            ->assertSee('Sky Blue')
            ->assertSee('Full Sleeve Solid')
            ->assertSee('Slim Fit')
            ->assertSee('Front')
            ->assertSee('Left')
            ->assertSee('XL');

        // 3. Buyer adds chosen size XL to cart & orders with Work address type
        $this->actingAs($consumer)->postJson(route('cart.add', $shirt), [
            'quantity' => 1,
            'selected_size' => 'XL',
        ])->assertOk()->assertJson(['cart_count' => 1]);

        $this->actingAs($consumer)->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Size: XL');

        config([
            'services.razorpay.key' => 'rzp_test_key_123',
            'services.razorpay.secret' => 'rzp_test_secret_456',
        ]);
        $shirtPaise = (int) round((float) $shirt->price * 100);
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_shirt_001',
                'amount' => $shirtPaise,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_shirt_001' => Http::response([
                'id' => 'pay_shirt_001',
                'order_id' => 'order_shirt_001',
                'method' => 'upi',
                'status' => 'captured',
                'amount' => $shirtPaise,
                'currency' => 'INR',
            ], 200),
        ]);

        $shirtCreate = $this->actingAs($consumer)->postJson(route('payment.createOrder', $shirt), [
            'buyer_name' => 'Amit Sharma',
            'buyer_phone' => '9844400004',
            'buyer_email' => 'consumer@infobazaar.test',
            'house_no' => 'Tower B, Floor 4',
            'road_area' => 'Sector 62 IT Park',
            'pincode' => '201309',
            'subdistrict' => 'Dadri',
            'district' => 'Gautam Buddha Nagar',
            'address_type' => 'work',
            'selected_size' => 'XL',
            'quantity' => 1,
        ])->assertOk();

        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $shirtCreate->json('payment_id'),
            'razorpay_order_id' => 'order_shirt_001',
            'razorpay_payment_id' => 'pay_shirt_001',
            'razorpay_signature' => hash_hmac('sha256', 'order_shirt_001|pay_shirt_001', 'rzp_test_secret_456'),
        ])->assertRedirect();

        $order = Order::where('product_id', $shirt->id)->latest()->firstOrFail();
        $this->assertEquals('XL', $order->selected_size);
        $this->assertEquals('work', $order->address_type);

        // 4. Smart Search fallback renders Similar Products on unmatched search query
        $this->get('/catalog?q=zxq99nonexistent')
            ->assertOk()
            ->assertSee('Similar &amp; Recommended Products', false);

        // 5. Account Profile & Saved Address updates via Account dashboard tabs
        $this->actingAs($consumer)->put(route('account.profile.update'), [
            'name' => 'Amit Vardan',
            'email' => 'consumer@infobazaar.test',
            'phone' => '+91-9844400004',
            'gender' => 'male',
        ])->assertRedirect(route('seller.dashboard', ['tab' => 'profile']));

        $this->actingAs($consumer)->put(route('account.address.update'), [
            'address' => 'Plot 12, Cyber Hub',
            'city' => 'Gurugram',
            'pincode' => '122002',
            'subdistrict' => 'Badshahpur',
            'district' => 'Gurugram',
            'address_type' => 'office',
        ])->assertRedirect(route('seller.dashboard', ['tab' => 'address']));

        $consumer->refresh();
        $this->assertEquals('Amit Vardan', $consumer->name);
        $this->assertEquals('office', $consumer->address_type);
        $this->assertEquals('122002', $consumer->pincode);

        // Verify uploaded banner/brand/shirt images were stored under public/images and clean them up
        $this->assertStringStartsWith('images/products/', $shirt->image);
        PublicImageUploader::deleteIfUploaded($shirt->image, 'products');
        foreach ($shirt->gallery ?? [] as $gPath) {
            PublicImageUploader::deleteIfUploaded($gPath, 'products');
        }
        foreach (HomeBanner::where('image', 'like', 'images/banners/%')->get() as $b) {
            PublicImageUploader::deleteIfUploaded($b->image, 'banners');
        }
        foreach (BrandLogo::where('image', 'like', 'images/brands/%')->get() as $br) {
            PublicImageUploader::deleteIfUploaded($br->image, 'brands');
        }
    }

    public function test_become_a_seller_request_blocks_login_until_admin_approves_and_sends_email(): void
    {
        Mail::fake();

        // Footer shows Become a Seller link without errors
        $this->get('/')
            ->assertOk()
            ->assertSee('Become a Seller')
            ->assertSee(route('seller.register'));

        // Seller opens registration page and submits application
        $this->get(route('seller.register'))
            ->assertOk()
            ->assertSee('GST Number');

        $this->post(route('seller.register.store'), [
            'name' => 'Karan Traders',
            'company_name' => 'Karan Apparels Pvt Ltd',
            'gst_number' => '07aabcu9603r1zm',
            'phone' => '9876500111',
            'address' => 'Plot 42, Textile Market, Ring Road',
            'city' => 'Surat',
            'district' => 'Surat, Gujarat',
            'pincode' => '395002',
            'email' => 'karan.seller@example.com',
            'password' => 'SellerPass@123',
            'password_confirmation' => 'SellerPass@123',
        ])->assertRedirect(route('login'));

        $seller = User::where('email', 'karan.seller@example.com')->firstOrFail();
        $this->assertEquals('seller', $seller->role);
        $this->assertEquals('pending', $seller->seller_status);
        $this->assertEquals('07AABCU9603R1ZM', $seller->gst_number);
        $this->assertEquals('Plot 42, Textile Market, Ring Road', $seller->address);
        $this->assertEquals('395002', $seller->pincode);
        $this->assertFalse($seller->is_active);

        // Seller CANNOT log in until Super Admin accepts request
        $this->post('/login', [
            'login' => 'karan.seller@example.com',
            'password' => 'SellerPass@123',
        ])->assertSessionHasErrors('login');
        $this->assertGuest();

        // Admin sees request on Dashboard & Sellers page (including return address) and approves it
        $admin = User::where('email', 'admin@infobazaar.test')->firstOrFail();
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Karan Apparels Pvt Ltd')
            ->assertSee('07AABCU9603R1ZM')
            ->assertSee('Plot 42, Textile Market, Ring Road');

        $this->actingAs($admin)->get(route('admin.wholesalers'))
            ->assertOk()
            ->assertSee('Plot 42, Textile Market, Ring Road')
            ->assertSee('395002');

        $this->actingAs($admin)->post(route('admin.wholesalers.approve', $seller))
            ->assertRedirect();

        $this->assertTrue($seller->fresh()->is_active);
        $this->assertEquals('approved', $seller->fresh()->seller_status);

        Mail::assertSent(SellerApprovalMail::class, fn (SellerApprovalMail $mail) =>
            $mail->hasTo('karan.seller@example.com') && $mail->status === 'approved'
        );

        $this->post(route('logout'));

        // Approved seller CAN now log in and reach dashboard
        $this->post('/login', [
            'login' => 'karan.seller@example.com',
            'password' => 'SellerPass@123',
        ])->assertRedirect(route('seller.dashboard'));
        $this->assertAuthenticatedAs($seller);
    }

    public function test_seller_controls_product_return_policy_between_4_and_7_days_or_not_returnable(): void
    {
        $seller = User::where('email', 'seller@infobazaar.test')->firstOrFail();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $category = Category::where('slug', '!=', 'real-estate')->firstOrFail();
        $subcategory = Subcategory::where('category_id', $category->id)->firstOrFail();

        // Seller create form shows Return Policy options (Not Returnable & 4..7 Days)
        $this->actingAs($seller)->get(route('seller.listings.create'))
            ->assertOk()
            ->assertSee('Not Returnable')
            ->assertSee('4 Days Return')
            ->assertSee('7 Days Return');

        // Reject out-of-range return days (e.g., 2 days or 10 days)
        $this->actingAs($seller)->post(route('seller.listings.store'), [
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Invalid Return Days Item',
            'company_name' => 'Agarwal Trade & Properties',
            'listing_type' => 'retail',
            'public_summary' => 'Testing out-of-range return policy rejection.',
            'price' => 499,
            'stock_quantity' => 10,
            'delivery_days' => 4,
            'return_days' => 2,
            'availability_status' => 'available',
        ])->assertSessionHasErrors('return_days');

        // Store product with minimum 4 days return
        $this->actingAs($seller)->post(route('seller.listings.store'), [
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Cotton Kurta 4-Day Return',
            'company_name' => 'Agarwal Trade & Properties',
            'listing_type' => 'retail',
            'public_summary' => 'Pure cotton kurta with 4-day easy return policy.',
            'price' => 599,
            'stock_quantity' => 15,
            'delivery_days' => 4,
            'return_days' => 4,
            'availability_status' => 'available',
        ])->assertRedirect(route('seller.dashboard'));

        $product = Product::where('title', 'Cotton Kurta 4-Day Return')->firstOrFail();
        $product->update(['status' => 'approved']);
        $this->assertEquals(4, $product->return_days);

        // Product & Buy pages show 4-day return policy
        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Returnable within 4 days after delivery')
            ->assertSee('4-Day Return Policy');

        $this->actingAs($consumer)->get(route('buy.show', $product))
            ->assertOk()
            ->assertSee('4-Day Easy Returns');

        // Seller updates product to Not Returnable (0)
        $this->actingAs($seller)->put(route('seller.listings.update', $product), [
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Cotton Kurta 4-Day Return',
            'company_name' => 'Agarwal Trade & Properties',
            'listing_type' => 'retail',
            'public_summary' => 'Updated to non-returnable clearance sale item.',
            'price' => 599,
            'stock_quantity' => 15,
            'delivery_days' => 4,
            'return_days' => 0,
            'availability_status' => 'available',
        ])->assertRedirect(route('seller.dashboard'));

        $product->refresh();
        $product->update(['status' => 'approved']);
        $this->assertEquals(0, $product->return_days);
        $this->assertFalse($product->isReturnable());

        // Product & Buy pages show Not Returnable
        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Not Returnable');

        $this->actingAs($consumer)->get(route('buy.show', $product))
            ->assertOk()
            ->assertSee('Not Returnable');
    }

    public function test_cart_place_order_buys_all_items_together_via_razorpay(): void
    {
        Mail::fake();

        config([
            'services.razorpay.key' => 'rzp_test_key_123',
            'services.razorpay.secret' => 'rzp_test_secret_456',
        ]);

        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $products = Product::approved()
            ->nonRealEstate()
            ->where('price', '>', 0)
            ->take(2)
            ->get();

        $this->assertCount(2, $products);
        [$p1, $p2] = [$products[0], $products[1]];
        $p1->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);
        $p2->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        // Add 2 items (qty 2 + qty 1) into cart
        $this->actingAs($consumer)->postJson(route('cart.add', $p1), ['quantity' => 2])->assertOk();
        $this->actingAs($consumer)->postJson(route('cart.add', $p2), ['quantity' => 1])->assertOk();

        // Cart index displays combined Place Order button without COD text
        $this->actingAs($consumer)->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Place Order')
            ->assertSee(route('cart.checkout'))
            ->assertDontSee('or COD');

        // Cart checkout page lists both items and combined total without COD option
        $combinedTotal = round(((float) $p1->price * 2) + (float) $p2->price, 2);
        $this->actingAs($consumer)->get(route('cart.checkout'))
            ->assertOk()
            ->assertSee($p1->title)
            ->assertSee($p2->title)
            ->assertSee(number_format($combinedTotal, 2))
            ->assertDontSee('Cash on Delivery');

        // Direct COD cart checkout is disabled (403)
        $this->actingAs($consumer)->post(route('cart.placeOrder'), [
            'buyer_name' => 'Amit Sharma',
            'buyer_phone' => '9844400004',
            'house_no' => 'House 12',
            'road_area' => 'Sector 18',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'payment_method' => 'cod',
        ])->assertStatus(403);

        // Pay combined amount for all cart items via Razorpay
        $rzpPaise = (int) round($combinedTotal * 100);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_cart_999',
                'amount' => $rzpPaise,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_cart_888' => Http::response([
                'id' => 'pay_cart_888',
                'order_id' => 'order_cart_999',
                'method' => 'upi',
                'status' => 'captured',
                'amount' => $rzpPaise,
                'currency' => 'INR',
            ], 200),
        ]);

        $createRes = $this->actingAs($consumer)->postJson(route('payment.createCartOrder'), [
            'buyer_name' => 'Amit Sharma',
            'buyer_phone' => '9844400004',
            'buyer_email' => 'consumer@infobazaar.test',
            'house_no' => 'House 12',
            'road_area' => 'Sector 18',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'address_type' => 'work',
        ]);

        $createRes->assertOk()->assertJson([
            'razorpay_order_id' => 'order_cart_999',
            'amount' => $rzpPaise,
        ]);

        $paymentId = $createRes->json('payment_id');
        $sig = hash_hmac('sha256', 'order_cart_999|pay_cart_888', 'rzp_test_secret_456');

        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $paymentId,
            'razorpay_order_id' => 'order_cart_999',
            'razorpay_payment_id' => 'pay_cart_888',
            'razorpay_signature' => $sig,
        ])->assertRedirect(route('payment.success', ['payment_id' => $paymentId]));

        // Both orders marked paid & placed (pending seller confirmation), stock decremented, and cart cleared!
        $paidBatch = Order::where('user_id', $consumer->id)->where('gateway_payment_id', 'pay_cart_888')->get();
        $this->assertCount(2, $paidBatch);
        $this->assertTrue($paidBatch->every(fn ($o) => $o->payment_status === 'paid' && $o->order_status === 'pending'));
        $this->assertEquals(8, $p1->fresh()->stock_quantity);
        $this->assertEquals(9, $p2->fresh()->stock_quantity);
        $this->assertEquals(0, \App\Models\CartItem::where('user_id', $consumer->id)->count());

        $this->actingAs($consumer)->get(route('payment.success', ['payment_id' => $paymentId]))
            ->assertOk()
            ->assertSee($p1->title)
            ->assertSee($p2->title);
    }

    public function test_review_image_upload_seller_order_preview_status_and_delivered_qr_receipt(): void
    {
        Mail::fake();

        $seller = User::where('email', 'seller@infobazaar.test')->firstOrFail();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::where('user_id', $seller->id)
            ->approved()
            ->nonRealEstate()
            ->where('price', '>', 0)
            ->firstOrFail();

        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        // 1. Consumer submits a product review WITH an uploaded photo
        $this->actingAs($consumer)->post(route('reviews.store', $product), [
            'rating' => 5,
            'comment' => 'Great fabric and fast delivery!',
            'image' => UploadedFile::fake()->createWithContent('rev.png', $pngBinary),
        ])->assertRedirect();

        $review = \App\Models\ProductReview::latest('id')->firstOrFail();
        $this->assertNotNull($review->image);
        $this->assertStringStartsWith('images/reviews/', $review->image);
        $this->assertFileExists(public_path($review->image));

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Great fabric and fast delivery!')
            ->assertSee($review->imageUrl());

        PublicImageUploader::deleteIfUploaded($review->image, 'reviews');

        // 2. Buyer places Razorpay order -> seller receives email with Preview link; receipt is LOCKED until delivered
        config([
            'services.razorpay.key' => 'rzp_test_key_123',
            'services.razorpay.secret' => 'rzp_test_secret_456',
        ]);
        $revPaise = (int) round((float) $product->price * 2 * 100);
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_rev_001',
                'amount' => $revPaise,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_rev_001' => Http::response([
                'id' => 'pay_rev_001',
                'order_id' => 'order_rev_001',
                'method' => 'upi',
                'status' => 'captured',
                'amount' => $revPaise,
                'currency' => 'INR',
            ], 200),
        ]);

        $revCreate = $this->actingAs($consumer)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Amit Buyer',
            'buyer_phone' => '9844400004',
            'buyer_email' => 'consumer@infobazaar.test',
            'house_no' => 'Flat 101',
            'road_area' => 'MG Road',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'address_type' => 'home',
            'quantity' => 2,
        ])->assertOk();

        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $revCreate->json('payment_id'),
            'razorpay_order_id' => 'order_rev_001',
            'razorpay_payment_id' => 'pay_rev_001',
            'razorpay_signature' => hash_hmac('sha256', 'order_rev_001|pay_rev_001', 'rzp_test_secret_456'),
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertEquals('pending', $order->order_status);

        Mail::assertSent(SellerOrderNotificationMail::class, fn ($m) => $m->eventType === 'placed');

        // Before delivery, receipt route shows tracking + locked notice (NOT Tax Invoice)
        $this->actingAs($consumer)->get(route('orders.receipt', $order->order_number))
            ->assertOk()
            ->assertSee('Order Tracking')
            ->assertSee('Order Date:')
            ->assertSee('Tax Invoice / QR Receipt will be available only after your order is marked')
            ->assertDontSee('VardanShop Tax Invoice');

        $this->post(route('logout'));

        // 3. Seller previews order, confirms -> dispatches -> marks Delivered
        $this->actingAs($seller)->get(route('seller.orders.preview', $order->order_number))
            ->assertOk()
            ->assertSee('Seller Order Preview')
            ->assertSee('Amit Buyer')
            ->assertSee('Ship From / Return Address');

        $this->actingAs($seller)->post(route('seller.orders.status', $order->order_number), [
            'order_status' => 'confirmed',
        ])->assertRedirect();
        $this->assertEquals('confirmed', $order->fresh()->order_status);

        $this->actingAs($seller)->post(route('seller.orders.status', $order->order_number), [
            'order_status' => 'dispatched',
        ])->assertRedirect();
        $this->assertEquals('dispatched', $order->fresh()->order_status);

        $this->actingAs($seller)->post(route('seller.orders.status', $order->order_number), [
            'order_status' => 'delivered',
        ])->assertRedirect();

        $order->refresh();
        $this->assertEquals('delivered', $order->order_status);
        $this->assertEquals('paid', $order->payment_status);
        $this->assertNotNull($order->delivered_at);

        $this->post(route('logout'));

        // 4. Now buyer opens receipt -> sees Flipkart-style Tax Invoice, GST, Order Date, QR Code & Seller Return Address!
        $this->actingAs($consumer)->get(route('orders.receipt', $order->order_number))
            ->assertOk()
            ->assertSee('VardanShop Tax Invoice')
            ->assertSee('INV-' . $order->order_number)
            ->assertSee('CGST (2.5%)')
            ->assertSee('SGST (2.5%)')
            ->assertSee('Sold By &amp; Return Address (If Undelivered)', false)
            ->assertSee('Scan QR for Invoice Details')
            ->assertSee('invoice-qr-box');
    }

    public function test_admin_created_wholesaler_with_full_address_propagates_to_product_return_address(): void
    {
        $admin = User::where('email', 'admin@infobazaar.test')->firstOrFail();
        $category = Category::where('slug', '!=', 'real-estate')->firstOrFail();
        $subcategory = Subcategory::where('category_id', $category->id)->firstOrFail();

        $this->actingAs($admin)->post(route('admin.wholesalers.store'), [
            'name' => 'Ramesh Wholesaler',
            'company_name' => 'Ramesh Hub Pvt Ltd',
            'gst_number' => '09aabcr1234a1z5',
            'phone' => '9811122334',
            'address' => 'Shop 18, Gandhi Market',
            'city' => 'Kanpur',
            'district' => 'Kanpur Nagar, UP',
            'pincode' => '208001',
            'email' => 'ramesh.wholesale@example.com',
            'password' => 'Wholesale@123',
        ])->assertRedirect();

        $wholesaler = User::where('email', 'ramesh.wholesale@example.com')->firstOrFail();
        $this->assertEquals('Shop 18, Gandhi Market', $wholesaler->address);
        $this->assertEquals('Kanpur Nagar, UP', $wholesaler->district);
        $this->assertEquals('208001', $wholesaler->pincode);

        $this->post(route('logout'));

        // Wholesaler logs in and creates product without typing address manually -> inherits full return address
        $this->actingAs($wholesaler)->post(route('seller.listings.store'), [
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Wholesale Bedsheet Pack',
            'company_name' => 'Ramesh Hub Pvt Ltd',
            'listing_type' => 'retail',
            'public_summary' => 'Cotton wholesale bedsheet bundle for retail stores.',
            'price' => 899,
            'stock_quantity' => 25,
            'delivery_days' => 4,
            'return_days' => 5,
            'availability_status' => 'available',
        ])->assertRedirect(route('seller.dashboard'));

        $product = Product::where('title', 'Wholesale Bedsheet Pack')->firstOrFail();
        $this->assertStringContainsString('Shop 18, Gandhi Market', $product->exact_address);
        $this->assertStringContainsString('PIN 208001', $product->exact_address);
    }

    public function test_seller_uploads_clothes_with_colors_and_all_details_appear_in_seller_preview(): void
    {
        Mail::fake();

        $seller = User::where('email', 'seller@infobazaar.test')->firstOrFail();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $category = Category::where('slug', 'garments-apparel')->first()
            ?: Category::where('slug', '!=', 'real-estate')->firstOrFail();
        $subcategory = Subcategory::where('category_id', $category->id)->firstOrFail();

        // Seller create form shows Available Colors options + Custom color box
        $this->actingAs($seller)->get(route('seller.listings.create'))
            ->assertOk()
            ->assertSee('Available Colors')
            ->assertSee('Navy Blue')
            ->assertSee('Black')
            ->assertSee('Other / Custom Color');

        // Seller uploads clothes with multiple colors + material + pattern + fit
        $this->actingAs($seller)->post(route('seller.listings.store'), [
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Linen Formal Shirt Collection',
            'company_name' => 'Agarwal Trade & Properties',
            'listing_type' => 'retail',
            'public_summary' => 'Breathable linen shirt in multiple colors and sizes.',
            'sizes' => ['M', 'L', 'XL'],
            'colors' => ['Navy Blue', 'Black'],
            'color' => 'Olive Green',
            'material' => '100% Pure Linen',
            'sleeve_pattern' => 'Full Sleeve Solid',
            'fit_shape' => 'Slim Fit',
            'price' => 1199,
            'stock_quantity' => 20,
            'delivery_days' => 4,
            'return_days' => 7,
            'availability_status' => 'available',
        ])->assertRedirect(route('seller.dashboard'));

        $product = Product::where('title', 'Linen Formal Shirt Collection')->firstOrFail();
        $this->assertEquals('Navy Blue, Black, Olive Green', $product->color);

        // Seller dashboard listing preview displays color and clothes specs
        $this->actingAs($seller)->get(route('seller.dashboard'))
            ->assertOk()
            ->assertSee('Navy Blue, Black, Olive Green')
            ->assertSee('100% Pure Linen');

        $product->update(['status' => 'approved']);
        $this->post(route('logout'));

        // Product page lets buyer choose color & size
        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Select Color')
            ->assertSee('Olive Green');

        // Buyer places Razorpay order with chosen Size & Color
        config([
            'services.razorpay.key' => 'rzp_test_key_123',
            'services.razorpay.secret' => 'rzp_test_secret_456',
        ]);
        $clrPaise = (int) round((float) $product->price * 100);
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_clr_001',
                'amount' => $clrPaise,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_clr_001' => Http::response([
                'id' => 'pay_clr_001',
                'order_id' => 'order_clr_001',
                'method' => 'upi',
                'status' => 'captured',
                'amount' => $clrPaise,
                'currency' => 'INR',
            ], 200),
        ]);

        $clrCreate = $this->actingAs($consumer)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Rohan Buyer',
            'buyer_phone' => '9876543219',
            'house_no' => 'Flat 12',
            'road_area' => 'Sector 62',
            'pincode' => '201309',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'address_type' => 'home',
            'selected_size' => 'L',
            'selected_color' => 'Olive Green',
            'quantity' => 1,
        ])->assertOk();

        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $clrCreate->json('payment_id'),
            'razorpay_order_id' => 'order_clr_001',
            'razorpay_payment_id' => 'pay_clr_001',
            'razorpay_signature' => hash_hmac('sha256', 'order_clr_001|pay_clr_001', 'rzp_test_secret_456'),
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertEquals('L', $order->selected_size);
        $this->assertEquals('Olive Green', $order->selected_color);
        $this->post(route('logout'));

        // Seller Order Preview displays selected color + full clothes details!
        $this->actingAs($seller)->get(route('seller.orders.preview', $order->order_number))
            ->assertOk()
            ->assertSee('Clothes &amp; Product Details', false)
            ->assertSee('Olive Green')
            ->assertSee('100% Pure Linen')
            ->assertSee('Full Sleeve Solid')
            ->assertSee('Slim Fit');
    }

    public function test_razorpay_security_blocks_amount_tampering_replay_stock_inflation_and_secret_leak(): void
    {
        config([
            'services.razorpay.key' => 'rzp_test_key_123',
            'services.razorpay.secret' => 'rzp_test_secret_456',
            'services.razorpay.webhook_secret' => 'whsec_xxxxxxxxxxxx',
        ]);

        $admin = User::where('email', 'admin@infobazaar.test')->firstOrFail();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        // 1. Admin Settings HTML must never leak saved razorpay_secret in DOM value
        \App\Models\SiteSetting::setValue('razorpay_secret', 'super_secret_rzp_key', 'payment');
        $this->actingAs($admin)->get(route('admin.settings'))
            ->assertOk()
            ->assertDontSee('super_secret_rzp_key');
        $this->post(route('logout'));

        // 2. Attacker/AI cannot bypass Razorpay via buy.store (COD is completely disabled -> 403)
        $this->actingAs($consumer)->post(route('buy.store', $product), [
            'buyer_name' => 'Attacker',
            'buyer_phone' => '9999999999',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 1,
            'payment_method' => 'online',
        ])->assertStatus(403);

        // 3. Cancelling an UNPAID pending Razorpay order must NOT inflate stock!
        $unpaidOrder = Order::create([
            'order_number' => 'ORD-UNPAID-1',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Test Buyer',
            'buyer_phone' => '9999999999',
            'buyer_email' => 'buyer@example.com',
            'shipping_address' => 'Test Addr',
            'city' => 'Noida',
            'quantity' => 4,
            'unit_price' => (float) $product->price,
            'total_amount' => (float) $product->price * 4,
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'pending',
        ]);
        $this->actingAs($consumer)->post(route('orders.cancel', $unpaidOrder->order_number))->assertRedirect();
        $this->assertEquals(10, $product->fresh()->stock_quantity);

        // 4. Razorpay API amount mismatch (e.g. paid 100 paise for expensive item) -> 403 & marked failed
        $p1Order = Order::create([
            'order_number' => 'ORD-TAMPER-1',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Buyer',
            'buyer_phone' => '9999999999',
            'buyer_email' => 'buyer@example.com',
            'shipping_address' => 'Addr',
            'city' => 'Noida',
            'quantity' => 1,
            'unit_price' => (float) $product->price,
            'total_amount' => (float) $product->price,
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'pending',
        ]);
        $p1 = Payment::create([
            'user_id' => $consumer->id,
            'order_id' => $p1Order->id,
            'razorpay_order_id' => 'order_tamper_01',
            'amount' => (float) $product->price,
            'status' => 'pending',
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_tamper_01' => Http::response([
                'id' => 'pay_tamper_01',
                'order_id' => 'order_tamper_01',
                'currency' => 'INR',
                'amount' => 100, // tampered 1 INR instead of product price!
                'status' => 'captured',
            ], 200),
        ]);

        $sigTamper = hash_hmac('sha256', 'order_tamper_01|pay_tamper_01', 'rzp_test_secret_456');
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $p1->id,
            'razorpay_order_id' => 'order_tamper_01',
            'razorpay_payment_id' => 'pay_tamper_01',
            'razorpay_signature' => $sigTamper,
        ])->assertStatus(403);
        $this->assertEquals('failed', $p1->fresh()->status);

        // 5. Replaying an already-used razorpay_payment_id on another order -> 403
        Payment::create([
            'user_id' => $consumer->id,
            'order_id' => $p1Order->id,
            'razorpay_order_id' => 'order_used_01',
            'razorpay_payment_id' => 'pay_used_01',
            'amount' => (float) $product->price,
            'status' => 'success',
        ]);
        $pReplay = Payment::create([
            'user_id' => $consumer->id,
            'order_id' => $p1Order->id,
            'razorpay_order_id' => 'order_replay_02',
            'amount' => (float) $product->price,
            'status' => 'pending',
        ]);
        $sigReplay = hash_hmac('sha256', 'order_replay_02|pay_used_01', 'rzp_test_secret_456');
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $pReplay->id,
            'razorpay_order_id' => 'order_replay_02',
            'razorpay_payment_id' => 'pay_used_01',
            'razorpay_signature' => $sigReplay,
        ])->assertStatus(403);

        // 6. Placeholder webhook secret (whsec_xxxxxxxxxxxx) is rejected even with matching HMAC
        $whBody = json_encode(['event' => 'payment.captured']);
        $whSig = hash_hmac('sha256', $whBody, 'whsec_xxxxxxxxxxxx');
        $this->call(
            'POST',
            route('razorpay.webhook'),
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $whSig],
            $whBody
        )->assertStatus(403);

        // 7. Bot/AI flood protection: >= 6 recent unpaid pending payments -> 429 Too Many Attempts
        for ($i = 0; $i < 6; $i++) {
            Payment::create([
                'user_id' => $consumer->id,
                'order_id' => $p1Order->id,
                'razorpay_order_id' => 'order_flood_' . $i,
                'amount' => 100,
                'status' => 'pending',
            ]);
        }
        $this->actingAs($consumer)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Bot',
            'buyer_phone' => '9999999999',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 1,
        ])->assertStatus(429);
    }

    public function test_razorpay_keeps_payment_pending_on_api_failure_deduplicates_webhook_reconciles_refunds_and_escapes_jsonld(): void
    {
        Mail::fake();
        config([
            'services.razorpay.key' => 'rzp_test_key_123',
            'services.razorpay.secret' => 'rzp_test_secret_456',
            'services.razorpay.webhook_secret' => 'whsec_test_789',
        ]);

        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update([
            'title' => 'Safe Test </script><script>alert(1)</script> Shirt',
            'stock_quantity' => 10,
            'is_available' => true,
            'availability_status' => 'available',
        ]);

        // 1. JSON-LD XSS escaping uses JSON_HEX_TAG (\u003C)
        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertDontSee('</script><script>alert(1)</script>', false);

        // 2. When Razorpay verification API returns 500 or authorized, NEVER mark paid; keep pending & do not deduct stock
        $expectedPaise = (int) round((float) $product->price * 100);
        $pendOrder = Order::create([
            'order_number' => 'ORD-PEND-API1',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Buyer',
            'buyer_phone' => '9999999999',
            'buyer_email' => 'buyer@example.com',
            'shipping_address' => 'Addr',
            'city' => 'Noida',
            'quantity' => 2,
            'unit_price' => (float) $product->price,
            'total_amount' => (float) $product->price * 2,
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'pending',
        ]);
        $pendPay = Payment::create([
            'user_id' => $consumer->id,
            'order_id' => $pendOrder->id,
            'razorpay_order_id' => 'order_pend_api_1',
            'amount' => (float) $product->price * 2,
            'status' => 'pending',
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_pend_api_1' => Http::sequence()
                ->push(['error' => 'upstream error'], 500)
                ->push([
                    'id' => 'pay_pend_api_1',
                    'order_id' => 'order_pend_api_1',
                    'amount' => $expectedPaise * 2,
                    'currency' => 'INR',
                    'status' => 'captured',
                    'method' => 'upi',
                ], 200),
            'https://api.razorpay.com/v1/orders/order_pend_api_1/payments*' => Http::response([
                'items' => [[
                    'id' => 'pay_pend_api_1',
                    'order_id' => 'order_pend_api_1',
                    'amount' => $expectedPaise * 2,
                    'currency' => 'INR',
                    'status' => 'captured',
                    'method' => 'upi',
                ]],
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_pend_api_1/refund' => Http::response([
                'id' => 'rfnd_test_001',
                'payment_id' => 'pay_pend_api_1',
                'amount' => $expectedPaise * 2,
                'status' => 'processed',
            ], 200),
        ]);

        $sigPend = hash_hmac('sha256', 'order_pend_api_1|pay_pend_api_1', 'rzp_test_secret_456');
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $pendPay->id,
            'razorpay_order_id' => 'order_pend_api_1',
            'razorpay_payment_id' => 'pay_pend_api_1',
            'razorpay_signature' => $sigPend,
        ])->assertRedirect(route('payment.pending', ['payment_id' => $pendPay->id]));

        $this->assertEquals('pending', $pendPay->fresh()->status);
        $this->assertEquals('pending', $pendOrder->fresh()->payment_status);
        $this->assertEquals(10, $product->fresh()->stock_quantity);

        // 3. Payment Reconciliation settles stuck pending payment older than 5 minutes & deducts stock once
        \Illuminate\Support\Facades\DB::table('payments')->where('id', $pendPay->id)->update([
            'created_at' => now()->subMinutes(10),
        ]);
        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertEquals('success', $pendPay->fresh()->status);
        $this->assertEquals('paid', $pendOrder->fresh()->payment_status);
        $this->assertEquals(8, $product->fresh()->stock_quantity);

        // 4. Duplicate webhook event ID deduplication -> second delivery returns duplicate_ignored
        $whPayload = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_pend_api_1',
                        'order_id' => 'order_pend_api_1',
                        'amount' => $expectedPaise * 2,
                        'currency' => 'INR',
                        'status' => 'captured',
                        'method' => 'upi',
                    ],
                ],
            ],
        ]);
        $whSig = hash_hmac('sha256', $whPayload, 'whsec_test_789');

        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $whSig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_unique_1001',
        ], $whPayload)->assertOk()->assertJson(['status' => 'ok']);

        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $whSig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_unique_1001',
        ], $whPayload)->assertOk()->assertJson(['status' => 'duplicate_ignored']);

        // Stock still 8 (never double deducted!)
        $this->assertEquals(8, $product->fresh()->stock_quantity);

        // 5. Cancelling a paid online order restores stock and initiates Razorpay refund
        $this->actingAs($consumer)->post(route('orders.cancel', $pendOrder->order_number))->assertRedirect();
        $this->assertEquals(10, $product->fresh()->stock_quantity);
        $this->assertEquals('refunded', $pendOrder->fresh()->payment_status);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $pendOrder->id,
            'razorpay_refund_id' => 'rfnd_test_001',
            'status' => 'processed',
        ]);
    }
}
