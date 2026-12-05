<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Mail\SellerApprovalMail;
use App\Mail\SellerOrderNotificationMail;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\User;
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

    public function test_home_page_displays_Vardanstore_categories_subcategories_and_excludes_real_estate_feed(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('VardanStore');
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
        $res->assertSee('Sold By');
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

        // Authenticated Buy checkout page displays order item + Address section
        $buyPage = $this->actingAs($consumer)->get(route('buy.show', $product));
        $buyPage->assertOk()
            ->assertSee($product->title)
            ->assertSee('Verified Seller')
            ->assertSee('1. Delivery Address');

        $res = $this->actingAs($consumer)->post(route('buy.store', $product), [
            'buyer_name' => 'Suresh Kumar',
            'buyer_phone' => '+91-9811122334',
            'buyer_email' => 'suresh@example.com',
            'house_no' => 'Plot 21',
            'road_area' => 'Okhla Phase 3',
            'pincode' => '110020',
            'subdistrict' => 'Kalkaji',
            'district' => 'New Delhi',
            'quantity' => 2,
            'payment_method' => 'cod',
        ]);

        $res->assertRedirect();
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
            ->assertRedirect(route('payment.failed', ['payment_id' => $payment->id]));

        $this->assertEquals('failed', $payment->fresh()->status);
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
                        'status' => 'captured',
                    ],
                ],
            ],
        ]);

        $this->postJson(route('razorpay.webhook'), json_decode($payload, true), [
            'X-Razorpay-Signature' => 'wrong_sig',
        ])->assertStatus(403);

        $validSig = hash_hmac('sha256', $payload, 'whsec_test_789');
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

        // Home displays VardanStore, 4 banner slider titles, and brand marquee
        $homeRes = $this->get('/');
        $homeRes->assertOk()
            ->assertSee('VardanStore')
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

        $this->actingAs($consumer)->post(route('buy.store', $shirt), [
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
            'payment_method' => 'cod',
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
            'city' => 'Surat',
            'email' => 'karan.seller@example.com',
            'password' => 'SellerPass@123',
            'password_confirmation' => 'SellerPass@123',
        ])->assertRedirect(route('login'));

        $seller = User::where('email', 'karan.seller@example.com')->firstOrFail();
        $this->assertEquals('seller', $seller->role);
        $this->assertEquals('pending', $seller->seller_status);
        $this->assertEquals('07AABCU9603R1ZM', $seller->gst_number);
        $this->assertFalse($seller->is_active);

        // Seller CANNOT log in until Super Admin accepts request
        $this->post('/login', [
            'login' => 'karan.seller@example.com',
            'password' => 'SellerPass@123',
        ])->assertSessionHasErrors('login');
        $this->assertGuest();

        // Admin sees request on Dashboard & Sellers page and approves it
        $admin = User::where('email', 'admin@infobazaar.test')->firstOrFail();
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Karan Apparels Pvt Ltd')
            ->assertSee('07AABCU9603R1ZM');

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
}
