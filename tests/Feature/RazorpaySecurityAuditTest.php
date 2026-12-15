<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\InfoUnlock;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\User;
use Database\Seeders\MarketplaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RazorpaySecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MarketplaceSeeder::class);
        config([
            'services.razorpay.key' => 'rzp_test_key_123',
            'services.razorpay.secret' => 'rzp_test_secret_456',
            'services.razorpay.webhook_secret' => 'whsec_test_789',
        ]);
    }

    private function createPendingOrderAndPayment(User $consumer, Product $product, int $qty, string $rzpOrderId): array
    {
        $total = round((float) $product->price * $qty, 2);
        $order = Order::create([
            'order_number' => 'ORD-SEC-' . strtoupper(substr(md5($rzpOrderId), 0, 6)),
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Audit Buyer',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'audit@example.com',
            'shipping_address' => 'Sector 18, Noida',
            'city' => 'Noida',
            'quantity' => $qty,
            'unit_price' => (float) $product->price,
            'total_amount' => $total,
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'pending',
        ]);

        $payment = Payment::create([
            'user_id' => $consumer->id,
            'order_id' => $order->id,
            'razorpay_order_id' => $rzpOrderId,
            'payment_method' => 'razorpay',
            'amount' => $total,
            'status' => 'pending',
        ]);

        return [$order, $payment, (int) round($total * 100)];
    }

    public function test_successful_captured_payment_and_stock_deducted_only_once(): void
    {
        Mail::fake();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        [$order, $payment, $paise] = $this->createPendingOrderAndPayment($consumer, $product, 2, 'order_cap_01');

        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_cap_01' => Http::response([
                'id' => 'pay_cap_01',
                'order_id' => 'order_cap_01',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ], 200),
        ]);

        $sig = hash_hmac('sha256', 'order_cap_01|pay_cap_01', 'rzp_test_secret_456');

        // 1. First verify -> marks paid & deducts stock once (10 -> 8)
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $payment->id,
            'razorpay_order_id' => 'order_cap_01',
            'razorpay_payment_id' => 'pay_cap_01',
            'razorpay_signature' => $sig,
        ])->assertRedirect(route('payment.success', ['payment_id' => $payment->id]));

        $this->assertEquals('success', $payment->fresh()->status);
        $this->assertEquals('paid', $order->fresh()->payment_status);
        $this->assertEquals(8, $product->fresh()->stock_quantity);

        // 2. Duplicate payment verification on same payment -> still 8 stock
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $payment->id,
            'razorpay_order_id' => 'order_cap_01',
            'razorpay_payment_id' => 'pay_cap_01',
            'razorpay_signature' => $sig,
        ])->assertRedirect(route('payment.success', ['payment_id' => $payment->id]));

        $this->assertEquals(8, $product->fresh()->stock_quantity);

        // 3. Duplicate / late webhook for same captured payment -> still 8 stock
        $whPayload = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_cap_01',
                'order_id' => 'order_cap_01',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ]]],
        ]);
        $whSig = hash_hmac('sha256', $whPayload, 'whsec_test_789');

        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $whSig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_cap_01',
        ], $whPayload)->assertOk()->assertJson(['status' => 'ok']);

        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $whSig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_cap_01',
        ], $whPayload)->assertOk()->assertJson(['status' => 'duplicate_ignored']);

        $this->assertEquals(8, $product->fresh()->stock_quantity);
    }

    public function test_failed_payment_and_pending_authorized_payment_flows(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        // Pending (authorized, not yet captured) -> remains pending, no stock deduction
        [$orderAuth, $payAuth, $paiseAuth] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_auth_01');
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_auth_01' => Http::response([
                'id' => 'pay_auth_01',
                'order_id' => 'order_auth_01',
                'amount' => $paiseAuth,
                'currency' => 'INR',
                'status' => 'authorized',
                'method' => 'card',
            ], 200),
        ]);

        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $payAuth->id,
            'razorpay_order_id' => 'order_auth_01',
            'razorpay_payment_id' => 'pay_auth_01',
            'razorpay_signature' => hash_hmac('sha256', 'order_auth_01|pay_auth_01', 'rzp_test_secret_456'),
        ])->assertRedirect(route('payment.pending', ['payment_id' => $payAuth->id]));

        $this->assertEquals('pending', $payAuth->fresh()->status);
        $this->assertEquals(10, $product->fresh()->stock_quantity);

        // Failed payment from Razorpay API -> marked failed
        [$orderFail, $payFail, $paiseFail] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_fail_api_01');
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_fail_api_01' => Http::response([
                'id' => 'pay_fail_api_01',
                'order_id' => 'order_fail_api_01',
                'amount' => $paiseFail,
                'currency' => 'INR',
                'status' => 'failed',
                'method' => 'netbanking',
            ], 200),
        ]);

        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $payFail->id,
            'razorpay_order_id' => 'order_fail_api_01',
            'razorpay_payment_id' => 'pay_fail_api_01',
            'razorpay_signature' => hash_hmac('sha256', 'order_fail_api_01|pay_fail_api_01', 'rzp_test_secret_456'),
        ])->assertRedirect(route('payment.failed', ['payment_id' => $payFail->id]));

        $this->assertEquals('failed', $payFail->fresh()->status);
        $this->assertEquals('failed', $orderFail->fresh()->payment_status);
        $this->assertEquals(10, $product->fresh()->stock_quantity);
    }

    public function test_invalid_signature_wrong_amount_wrong_currency_wrong_order_id_and_network_failure(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        // 1. Invalid signature -> returns error without changing Payment or Order status
        [$oSig, $pSig] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_bad_sig_01');
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $pSig->id,
            'razorpay_order_id' => 'order_bad_sig_01',
            'razorpay_payment_id' => 'pay_bad_sig_01',
            'razorpay_signature' => 'bad_signature_value',
        ])->assertRedirect(route('payment.pending', ['payment_id' => $pSig->id]))
          ->assertSessionHas('error');
        $this->assertEquals('pending', $pSig->fresh()->status);
        $this->assertEquals('pending', $oSig->fresh()->payment_status);

        // 2. Wrong Razorpay order_id in verify payload -> 403
        [$oOrd, $pOrd] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_real_01');
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $pOrd->id,
            'razorpay_order_id' => 'order_wrong_99',
            'razorpay_payment_id' => 'pay_ord_01',
            'razorpay_signature' => hash_hmac('sha256', 'order_wrong_99|pay_ord_01', 'rzp_test_secret_456'),
        ])->assertStatus(403);
        $this->assertEquals('pending', $pOrd->fresh()->status);

        // 3. Wrong order_id returned by Razorpay API -> 403
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_wrong_api_ord' => Http::response([
                'id' => 'pay_wrong_api_ord',
                'order_id' => 'order_someone_else',
                'amount' => (int) round((float) $product->price * 100),
                'currency' => 'INR',
                'status' => 'captured',
            ], 200),
        ]);
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $pOrd->id,
            'razorpay_order_id' => 'order_real_01',
            'razorpay_payment_id' => 'pay_wrong_api_ord',
            'razorpay_signature' => hash_hmac('sha256', 'order_real_01|pay_wrong_api_ord', 'rzp_test_secret_456'),
        ])->assertStatus(403);

        // 4. Wrong currency (USD instead of INR) -> 403 & marked failed
        [$oCur, $pCur, $paiseCur] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_bad_cur_01');
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_bad_cur_01' => Http::response([
                'id' => 'pay_bad_cur_01',
                'order_id' => 'order_bad_cur_01',
                'amount' => $paiseCur,
                'currency' => 'USD',
                'status' => 'captured',
            ], 200),
        ]);
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $pCur->id,
            'razorpay_order_id' => 'order_bad_cur_01',
            'razorpay_payment_id' => 'pay_bad_cur_01',
            'razorpay_signature' => hash_hmac('sha256', 'order_bad_cur_01|pay_bad_cur_01', 'rzp_test_secret_456'),
        ])->assertStatus(403);
        $this->assertEquals('failed', $pCur->fresh()->status);

        // 5. Wrong amount -> 403 & marked failed
        [$oAmt, $pAmt] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_bad_amt_01');
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_bad_amt_01' => Http::response([
                'id' => 'pay_bad_amt_01',
                'order_id' => 'order_bad_amt_01',
                'amount' => 100,
                'currency' => 'INR',
                'status' => 'captured',
            ], 200),
        ]);
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $pAmt->id,
            'razorpay_order_id' => 'order_bad_amt_01',
            'razorpay_payment_id' => 'pay_bad_amt_01',
            'razorpay_signature' => hash_hmac('sha256', 'order_bad_amt_01|pay_bad_amt_01', 'rzp_test_secret_456'),
        ])->assertStatus(403);
        $this->assertEquals('failed', $pAmt->fresh()->status);

        // 6. Razorpay API network failure (ConnectionException) -> stays pending, stock untouched
        [$oNet, $pNet] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_net_fail_01');
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });
        $this->actingAs($consumer)->post(route('payment.verify'), [
            'payment_id' => $pNet->id,
            'razorpay_order_id' => 'order_net_fail_01',
            'razorpay_payment_id' => 'pay_net_fail_01',
            'razorpay_signature' => hash_hmac('sha256', 'order_net_fail_01|pay_net_fail_01', 'rzp_test_secret_456'),
        ])->assertRedirect(route('payment.pending', ['payment_id' => $pNet->id]));
        $this->assertEquals('pending', $pNet->fresh()->status);
        $this->assertEquals('pending', $oNet->fresh()->payment_status);
        $this->assertEquals(10, $product->fresh()->stock_quantity);
    }

    public function test_refund_success_and_refund_failure_flows(): void
    {
        Mail::fake();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        // 1. Refund success flow
        [$orderOk, $payOk, $paiseOk] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_ok');
        $payOk->update(['razorpay_payment_id' => 'pay_rfnd_ok', 'status' => 'success']);
        $orderOk->update(['payment_status' => 'paid', 'gateway_payment_id' => 'pay_rfnd_ok']);

        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_rfnd_ok/refund' => Http::response([
                'id' => 'rfnd_ok_01',
                'payment_id' => 'pay_rfnd_ok',
                'amount' => $paiseOk,
                'status' => 'processed',
            ], 200),
        ]);

        $this->actingAs($consumer)->post(route('orders.cancel', $orderOk->order_number))->assertRedirect();
        $this->assertEquals('refunded', $orderOk->fresh()->payment_status);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $orderOk->id,
            'razorpay_refund_id' => 'rfnd_ok_01',
            'status' => 'processed',
        ]);

        // 2. Refund failure flow (400 API failure + refund.failed webhook) -> NEVER marked refunded!
        [$orderBad, $payBad, $paiseBad] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_bad');
        $payBad->update(['razorpay_payment_id' => 'pay_rfnd_bad', 'status' => 'success']);
        $orderBad->update(['payment_status' => 'paid', 'gateway_payment_id' => 'pay_rfnd_bad']);

        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_rfnd_bad/refund' => Http::response([
                'error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Refund rejected'],
            ], 400),
        ]);

        $this->actingAs($consumer)->post(route('orders.cancel', $orderBad->order_number))->assertRedirect();
        $this->assertEquals('refund_failed', $orderBad->fresh()->payment_status);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $orderBad->id,
            'status' => 'failed',
        ]);

        // Also test refund.failed webhook updating an initiated pending refund to failed
        PaymentRefund::create([
            'payment_id' => $payBad->id,
            'order_id' => $orderBad->id,
            'razorpay_refund_id' => 'rfnd_wh_fail_01',
            'razorpay_payment_id' => 'pay_rfnd_bad',
            'amount' => (float) $orderBad->total_amount,
            'status' => 'pending',
        ]);
        $orderBad->update(['payment_status' => 'refund_initiated']);

        $whBody = json_encode([
            'event' => 'refund.failed',
            'payload' => [
                'refund' => [
                    'entity' => [
                        'id' => 'rfnd_wh_fail_01',
                        'payment_id' => 'pay_rfnd_bad',
                        'currency' => 'INR',
                        'status' => 'failed',
                    ],
                ],
            ],
        ]);
        $whSig = hash_hmac('sha256', $whBody, 'whsec_test_789');
        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $whSig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_rfnd_fail_01',
        ], $whBody)->assertOk()->assertJson(['status' => 'ok']);

        $this->assertEquals('failed', PaymentRefund::where('razorpay_refund_id', 'rfnd_wh_fail_01')->firstOrFail()->status);
        $this->assertEquals('refund_failed', $orderBad->fresh()->payment_status);
    }

    public function test_cart_transaction_rolls_back_all_orders_when_later_item_fails_validation(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $products = Product::approved()->nonRealEstate()->where('price', '>=', 100)->take(2)->get();
        $this->assertCount(2, $products);
        [$p1, $p2] = [$products[0], $products[1]];
        $p1->update(['stock_quantity' => 5, 'is_available' => true, 'availability_status' => 'available']);
        $p2->update(['stock_quantity' => 5, 'is_available' => true, 'availability_status' => 'available']);

        $this->actingAs($consumer)->postJson(route('cart.add', $p1), ['quantity' => 1])->assertOk();
        $this->actingAs($consumer)->postJson(route('cart.add', $p2), ['quantity' => 2])->assertOk();

        $totalPaise = (int) round(((float) $p1->price + ((float) $p2->price * 2)) * 100);

        // Simulate $p2 becoming out of stock right as Razorpay order API returns -> DB::transaction fails on item 2
        Http::fake([
            'https://api.razorpay.com/v1/orders' => function () use ($p2, $totalPaise) {
                $p2->update(['stock_quantity' => 1]);
                return Http::response([
                    'id' => 'order_cart_rollback',
                    'amount' => $totalPaise,
                    'currency' => 'INR',
                    'status' => 'created',
                ], 200);
            },
        ]);

        $beforeOrders = Order::count();
        $beforePayments = Payment::count();

        $this->actingAs($consumer)->postJson(route('payment.createCartOrder'), [
            'buyer_name' => 'Rollback Buyer',
            'buyer_phone' => '9876543210',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
        ])->assertStatus(422);

        // Item 1 order must be rolled back completely!
        $this->assertEquals($beforeOrders, Order::count());
        $this->assertEquals($beforePayments, Payment::count());
    }

    public function test_forged_mark_failed_and_late_failed_webhook_respect_payment_states(): void
    {
        Mail::fake();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        // 1. Forged browser markFailed request does NOT mark pending payment as failed
        [$o1, $p1] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_forged_fail_01');
        $this->actingAs($consumer)->post(route('payment.markFailed'), [
            'payment_id' => $p1->id,
            'razorpay_payment_id' => 'pay_fake_123',
        ])->assertRedirect(route('payment.pending', ['payment_id' => $p1->id]))
          ->assertSessionHas('error');

        $this->assertEquals('pending', $p1->fresh()->status);
        $this->assertEquals('pending', $o1->fresh()->payment_status);

        // 2. Late payment.failed webhook does NOT downgrade an already successful payment/order
        [$o2, $p2, $paise2] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_late_fail_01');
        $p2->update(['razorpay_payment_id' => 'pay_late_ok_01', 'status' => 'success']);
        $o2->update(['payment_status' => 'paid', 'gateway_payment_id' => 'pay_late_ok_01']);

        $lateFailPayload = json_encode([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_late_ok_01',
                'order_id' => 'order_late_fail_01',
                'amount' => $paise2,
                'currency' => 'INR',
                'status' => 'failed',
            ]]],
        ]);
        $sig = hash_hmac('sha256', $lateFailPayload, 'whsec_test_789');

        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $sig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_late_fail_01',
        ], $lateFailPayload)->assertOk();

        $this->assertEquals('success', $p2->fresh()->status);
        $this->assertEquals('paid', $o2->fresh()->payment_status);
    }

    public function test_strict_webhook_validation_order_paid_api_check_and_transient_retry(): void
    {
        Mail::fake();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        [$order, $payment, $paise] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_wh_strict_01');

        $postWebhook = function (array $payloadArr, string $eventId) {
            $body = json_encode($payloadArr);
            $sig = hash_hmac('sha256', $body, 'whsec_test_789');
            return $this->call('POST', route('razorpay.webhook'), [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => $sig,
                'HTTP_X_RAZORPAY_EVENT_ID' => $eventId,
            ], $body);
        };

        // 1. Missing amount -> 422 rejected, payment stays pending
        $postWebhook([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_strict_1',
                'order_id' => 'order_wh_strict_01',
                'currency' => 'INR',
                'status' => 'captured',
            ]]],
        ], 'evt_missing_amt')->assertStatus(422)->assertJson(['status' => 'amount_mismatch']);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 2. Missing currency -> 422 rejected, payment stays pending
        $postWebhook([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_strict_1',
                'order_id' => 'order_wh_strict_01',
                'amount' => $paise,
                'status' => 'captured',
            ]]],
        ], 'evt_missing_cur')->assertStatus(422)->assertJson(['status' => 'currency_mismatch']);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 3. Missing payment ID -> 422 rejected, payment stays pending
        $postWebhook([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'order_id' => 'order_wh_strict_01',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'captured',
            ]]],
        ], 'evt_missing_pid')->assertStatus(422)->assertJson(['status' => 'missing_payment_id']);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 4. payment.captured with status != captured -> 422 rejected, payment stays pending
        $postWebhook([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_strict_1',
                'order_id' => 'order_wh_strict_01',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'authorized',
            ]]],
        ], 'evt_not_captured')->assertStatus(422)->assertJson(['status' => 'payment_not_captured']);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 5. order.paid with no verified captured payment -> 422 rejected, payment stays pending
        Http::fake([
            'https://api.razorpay.com/v1/orders/order_wh_strict_01/payments*' => Http::response([
                'items' => [[
                    'id' => 'pay_auth_only',
                    'order_id' => 'order_wh_strict_01',
                    'amount' => $paise,
                    'currency' => 'INR',
                    'status' => 'authorized',
                ]],
            ], 200),
        ]);
        $postWebhook([
            'event' => 'order.paid',
            'payload' => ['order' => ['entity' => [
                'id' => 'order_wh_strict_01',
                'amount_paid' => $paise,
                'currency' => 'INR',
            ]]],
        ], 'evt_order_paid_no_cap')->assertStatus(422)->assertJson(['status' => 'no_verified_captured_payment']);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 6. Webhook retry after transient failure (503 on first order.paid API timeout, then 200 OK on retry with SAME event ID!)
        [$retryOrder, $retryPayment, $retryPaise] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_wh_retry_01');
        Http::fake([
            'https://api.razorpay.com/v1/orders/order_wh_retry_01/payments*' => Http::sequence()
                ->push(['error' => 'gateway timeout'], 503)
                ->push([
                    'items' => [[
                        'id' => 'pay_strict_retry_ok',
                        'order_id' => 'order_wh_retry_01',
                        'amount' => $retryPaise,
                        'currency' => 'INR',
                        'status' => 'captured',
                        'method' => 'upi',
                    ]],
                ], 200),
        ]);

        // First delivery hits 503 transient failure -> event NOT marked processed
        $postWebhook([
            'event' => 'order.paid',
            'payload' => ['order' => ['entity' => [
                'id' => 'order_wh_retry_01',
                'amount_paid' => $retryPaise,
                'currency' => 'INR',
            ]]],
        ], 'evt_order_paid_retry_1')->assertStatus(503);
        $this->assertEquals('pending', $retryPayment->fresh()->status);
        $this->assertDatabaseHas('webhook_events', [
            'event_id' => 'evt_order_paid_retry_1',
            'status' => 'failed_transient',
        ]);

        // Retry with SAME event ID now succeeds -> marks paid & deducts stock once
        $postWebhook([
            'event' => 'order.paid',
            'payload' => ['order' => ['entity' => [
                'id' => 'order_wh_retry_01',
                'amount_paid' => $retryPaise,
                'currency' => 'INR',
            ]]],
        ], 'evt_order_paid_retry_1')->assertOk()->assertJson(['status' => 'ok']);

        $this->assertEquals('success', $retryPayment->fresh()->status);
        $this->assertEquals('paid', $retryOrder->fresh()->payment_status);
        $this->assertEquals(9, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('webhook_events', [
            'event_id' => 'evt_order_paid_retry_1',
            'status' => 'processed',
        ]);
    }

    public function test_concurrent_checkout_reservation_and_oversell_capture_refund_protection(): void
    {
        Mail::fake();
        $buyer1 = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $buyer2 = User::create([
            'name' => 'Second Buyer',
            'email' => 'buyer2@example.com',
            'phone' => '9876540002',
            'password' => bcrypt('Secret@123'),
            'role' => 'consumer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 5, 'is_available' => true, 'availability_status' => 'available']);

        $paise4 = (int) round((float) $product->price * 4 * 100);
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_resv_u1',
                'amount' => $paise4,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_oversell_b1' => Http::response([
                'id' => 'pay_oversell_b1',
                'order_id' => 'order_race_b1',
                'amount' => $paise4,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_oversell_b2' => Http::response([
                'id' => 'pay_oversell_b2',
                'order_id' => 'order_race_b2',
                'amount' => $paise4,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_oversell_b2/refund' => Http::response([
                'id' => 'rfnd_oversell_b2',
                'payment_id' => 'pay_oversell_b2',
                'amount' => $paise4,
                'status' => 'processed',
            ], 200),
        ]);

        // 1. Buyer 1 checks out qty 4 -> succeeds without deducting stock before capture
        $this->actingAs($buyer1)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Buyer 1',
            'buyer_phone' => '9876543210',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 4,
        ])->assertOk();
        $this->assertEquals(5, $product->fresh()->stock_quantity);

        // 2. Concurrent Buyer 2 attempts qty 4 on remaining stock (5 - 4 = 1 available) -> 409 Conflict!
        $this->actingAs($buyer2)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Buyer 2',
            'buyer_phone' => '9876540002',
            'house_no' => 'H2',
            'road_area' => 'R2',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 4,
        ])->assertStatus(409);

        // 3. Even if two orders somehow both captured later -> first gets stock, second is cancelled + auto-refunded cleanly
        [$oRace1, $pRace1] = $this->createPendingOrderAndPayment($buyer1, $product, 4, 'order_race_b1');
        [$oRace2, $pRace2] = $this->createPendingOrderAndPayment($buyer2, $product, 4, 'order_race_b2');

        $this->actingAs($buyer1)->post(route('payment.verify'), [
            'payment_id' => $pRace1->id,
            'razorpay_order_id' => 'order_race_b1',
            'razorpay_payment_id' => 'pay_oversell_b1',
            'razorpay_signature' => hash_hmac('sha256', 'order_race_b1|pay_oversell_b1', 'rzp_test_secret_456'),
        ])->assertRedirect(route('payment.success', ['payment_id' => $pRace1->id]));
        $this->assertEquals(1, $product->fresh()->stock_quantity);

        $this->actingAs($buyer2)->post(route('payment.verify'), [
            'payment_id' => $pRace2->id,
            'razorpay_order_id' => 'order_race_b2',
            'razorpay_payment_id' => 'pay_oversell_b2',
            'razorpay_signature' => hash_hmac('sha256', 'order_race_b2|pay_oversell_b2', 'rzp_test_secret_456'),
        ]);

        // Stock was NOT oversold (remains 1), Race 2 order is cancelled + refunded!
        $this->assertEquals(1, $product->fresh()->stock_quantity);
        $this->assertEquals('cancelled', $oRace2->fresh()->order_status);
        $this->assertEquals('refunded', $oRace2->fresh()->payment_status);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $oRace2->id,
            'razorpay_refund_id' => 'rfnd_oversell_b2',
            'status' => 'processed',
        ]);
    }

    public function test_payment_captured_webhook_verifies_via_api_and_validates_event_id_header(): void
    {
        Mail::fake();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        [$order, $payment, $paise] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_wh_api_01');

        $payload = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_wh_api_01',
                'order_id' => 'order_wh_api_01',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ]]],
        ]);
        $sig = hash_hmac('sha256', $payload, 'whsec_test_789');

        // 1. Malformed X-Razorpay-Event-Id header -> 400 Bad Request
        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $sig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'bad event id with spaces!!',
        ], $payload)->assertStatus(400);

        // 2. Spoofed payment.captured webhook where Razorpay API says status=authorized (not captured) -> 422 rejected!
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_wh_api_01' => Http::sequence()
                ->push([
                    'id' => 'pay_wh_api_01',
                    'order_id' => 'order_wh_api_01',
                    'amount' => $paise,
                    'currency' => 'INR',
                    'status' => 'authorized',
                    'method' => 'upi',
                ], 200)
                ->push([
                    'id' => 'pay_wh_api_01',
                    'order_id' => 'order_wh_api_01',
                    'amount' => $paise,
                    'currency' => 'INR',
                    'status' => 'captured',
                    'method' => 'upi',
                ], 200),
        ]);

        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $sig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_spoof_cap_01',
        ], $payload)->assertStatus(422);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 3. Genuine payment.captured webhook (API confirms captured) -> 200 OK & dispatches afterCommit seller notification
        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $sig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_real_cap_01',
        ], $payload)->assertOk()->assertJson(['status' => 'ok']);

        $this->assertEquals('success', $payment->fresh()->status);
        $this->assertEquals('paid', $order->fresh()->payment_status);
        $this->assertEquals(9, $product->fresh()->stock_quantity);
        Mail::assertSent(\App\Mail\SellerOrderNotificationMail::class, fn ($m) => $m->eventType === 'placed');
    }

    public function test_same_user_cannot_double_reserve_stock_and_delayed_capture_respects_expiry(): void
    {
        Mail::fake();
        $user1 = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $user2 = User::create([
            'name' => 'Buyer Two',
            'email' => 'buyertwo_rev3@example.com',
            'phone' => '9876540099',
            'password' => bcrypt('Secret@123'),
            'role' => 'consumer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 5, 'is_available' => true, 'availability_status' => 'available']);

        $paise4 = (int) round((float) $product->price * 4 * 100);
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::sequence()
                ->push(['id' => 'order_same_u1_a', 'amount' => $paise4, 'currency' => 'INR', 'status' => 'created'], 200)
                ->push(['id' => 'order_user2_active', 'amount' => $paise4, 'currency' => 'INR', 'status' => 'created'], 200),
            'https://api.razorpay.com/v1/payments/pay_delayed_u1' => Http::response([
                'id' => 'pay_delayed_u1',
                'order_id' => 'order_same_u1_a',
                'amount' => $paise4,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_delayed_u1/refund' => Http::response([
                'id' => 'rfnd_delayed_u1',
                'payment_id' => 'pay_delayed_u1',
                'amount' => $paise4,
                'status' => 'processed',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_active_u2' => Http::response([
                'id' => 'pay_active_u2',
                'order_id' => 'order_user2_active',
                'amount' => $paise4,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ], 200),
        ]);

        // 1. Same user creates first pending checkout for qty 4 (stock = 5) -> 200 OK, stock NOT deducted pre-capture
        $firstCreate = $this->actingAs($user1)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Same User',
            'buyer_phone' => '9876543210',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 4,
        ])->assertOk();
        $this->assertEquals(5, $product->fresh()->stock_quantity);

        // 2. Same user tries second pending checkout for qty 4 -> BLOCKED (409) because 4 units are already reserved!
        $this->actingAs($user1)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Same User',
            'buyer_phone' => '9876543210',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 4,
        ])->assertStatus(409);

        // 3. Same user cart checkout for qty 4 -> ALSO blocked (409)!
        $this->actingAs($user1)->postJson(route('cart.add', $product), ['quantity' => 4])->assertOk();
        $this->actingAs($user1)->postJson(route('payment.createCartOrder'), [
            'buyer_name' => 'Same User',
            'buyer_phone' => '9876543210',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
        ])->assertStatus(409);

        // 4. First order reservation expires after 10 minutes -> User 2 can now reserve qty 4
        $expiredOrder = Order::where('user_id', $user1->id)->latest('id')->firstOrFail();
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $expiredOrder->id)->update([
            'created_at' => now()->subMinutes(12),
        ]);
        \Illuminate\Support\Facades\DB::table('payments')->where('id', $firstCreate->json('payment_id'))->update([
            'created_at' => now()->subMinutes(12),
        ]);

        $secondCreate = $this->actingAs($user2)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Buyer Two',
            'buyer_phone' => '9876540099',
            'house_no' => 'H2',
            'road_area' => 'R2',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 4,
        ])->assertOk();

        // 5. Delayed payment capture arrives for User 1's expired reservation while User 2 holds active reservation ->
        // MUST NOT steal User 2's active reservation or oversell! User 1's order is cancelled + refunded!
        $this->actingAs($user1)->post(route('payment.verify'), [
            'payment_id' => $firstCreate->json('payment_id'),
            'razorpay_order_id' => 'order_same_u1_a',
            'razorpay_payment_id' => 'pay_delayed_u1',
            'razorpay_signature' => hash_hmac('sha256', 'order_same_u1_a|pay_delayed_u1', 'rzp_test_secret_456'),
        ]);

        $this->assertEquals('cancelled', $expiredOrder->fresh()->order_status);
        $this->assertEquals('refunded', $expiredOrder->fresh()->payment_status);
        $this->assertEquals(5, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $expiredOrder->id,
            'razorpay_refund_id' => 'rfnd_delayed_u1',
            'status' => 'processed',
        ]);

        // 6. User 2 captures cleanly on active reservation -> stock drops 5 -> 1!
        $this->actingAs($user2)->post(route('payment.verify'), [
            'payment_id' => $secondCreate->json('payment_id'),
            'razorpay_order_id' => 'order_user2_active',
            'razorpay_payment_id' => 'pay_active_u2',
            'razorpay_signature' => hash_hmac('sha256', 'order_user2_active|pay_active_u2', 'rzp_test_secret_456'),
        ])->assertRedirect(route('payment.success', ['payment_id' => $secondCreate->json('payment_id')]));

        $this->assertEquals(1, $product->fresh()->stock_quantity);
    }

    public function test_reconcile_releases_expired_abandoned_reservation_and_refund_webhook_checks_payment_match(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 5, 'is_available' => true, 'availability_status' => 'available']);

        // 1. Expired abandoned order (>10m, zero Razorpay payments) is released by payments:reconcile
        [$abandonedOrder, $abandonedPay] = $this->createPendingOrderAndPayment($consumer, $product, 5, 'order_abandoned_01');
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $abandonedOrder->id)->update(['created_at' => now()->subMinutes(15)]);
        \Illuminate\Support\Facades\DB::table('payments')->where('id', $abandonedPay->id)->update(['created_at' => now()->subMinutes(15)]);

        Http::fake([
            'https://api.razorpay.com/v1/orders/order_abandoned_01/payments*' => Http::response(['items' => []], 200),
        ]);

        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertEquals('failed', $abandonedPay->fresh()->status);
        $this->assertEquals('cancelled', $abandonedOrder->fresh()->order_status);
        $this->assertEquals('failed', $abandonedOrder->fresh()->payment_status);

        // 2. Refund webhook MUST verify matching razorpay_refund_id AND razorpay_payment_id on same PaymentRefund row
        [$ord, $pay] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_wh_01');
        $pay->update(['razorpay_payment_id' => 'pay_rfnd_wh_real', 'status' => 'success']);
        $ord->update(['payment_status' => 'refund_initiated', 'gateway_payment_id' => 'pay_rfnd_wh_real']);

        $refundRow = PaymentRefund::create([
            'payment_id' => $pay->id,
            'order_id' => $ord->id,
            'razorpay_refund_id' => 'rfnd_match_01',
            'razorpay_payment_id' => 'pay_rfnd_wh_real',
            'amount' => (float) $ord->total_amount,
            'status' => 'pending',
        ]);

        // Mismatched payment_id in webhook -> 422 refund_payment_mismatch, row untouched!
        $badBody = json_encode([
            'event' => 'refund.processed',
            'payload' => ['refund' => ['entity' => [
                'id' => 'rfnd_match_01',
                'payment_id' => 'pay_wrong_999',
                'status' => 'processed',
            ]]],
        ]);
        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $badBody, 'whsec_test_789'),
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_rfnd_mismatch_1',
        ], $badBody)->assertStatus(422)->assertJson(['status' => 'refund_payment_mismatch']);

        $this->assertEquals('pending', $refundRow->fresh()->status);
        $this->assertEquals('refund_initiated', $ord->fresh()->payment_status);

        // Matching refund_id + payment_id -> 200 ok, then duplicate retry -> duplicate_ignored
        $goodBody = json_encode([
            'event' => 'refund.processed',
            'payload' => ['refund' => ['entity' => [
                'id' => 'rfnd_match_01',
                'payment_id' => 'pay_rfnd_wh_real',
                'status' => 'processed',
            ]]],
        ]);
        $goodSig = hash_hmac('sha256', $goodBody, 'whsec_test_789');

        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $goodSig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_rfnd_match_ok',
        ], $goodBody)->assertOk()->assertJson(['status' => 'ok']);

        $this->assertEquals('processed', $refundRow->fresh()->status);
        $this->assertEquals('refunded', $ord->fresh()->payment_status);
        $this->assertEquals('refunded', $pay->fresh()->status);

        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $goodSig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_rfnd_match_ok',
        ], $goodBody)->assertOk()->assertJson(['status' => 'duplicate_ignored']);
    }

    public function test_multi_variant_cart_checkout_reservation_and_atomic_stock_settlement(): void
    {
        Mail::fake();
        $buyer1 = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $buyer2 = User::create([
            'name' => 'Cart Racer',
            'email' => 'cart.racer@example.com',
            'phone' => '9876541111',
            'password' => bcrypt('Secret@123'),
            'role' => 'consumer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update([
            'price' => 250,
            'old_price' => 300,
            'stock_quantity' => 5,
            'is_available' => true,
            'availability_status' => 'available',
        ]);

        // Excess combined cart quantity across variants (3 + 3 = 6 > stock 5) must reject cleanly with zero partial rows
        CartItem::create([
            'user_id' => $buyer2->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'selected_size' => 'M',
        ]);
        CartItem::create([
            'user_id' => $buyer2->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'selected_size' => 'L',
        ]);
        $beforeOrdersCount = Order::count();
        $beforePaymentsCount = Payment::count();
        $this->actingAs($buyer2)->postJson(route('payment.createCartOrder'), [
            'buyer_name' => 'Buyer Two',
            'buyer_phone' => '9876541111',
            'house_no' => 'H2',
            'road_area' => 'R2',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
        ])->assertStatus(422);
        $this->assertEquals($beforeOrdersCount, Order::count());
        $this->assertEquals($beforePaymentsCount, Payment::count());
        CartItem::where('user_id', $buyer2->id)->delete();

        // Same user adds two variants (M qty 3 + L qty 2 = 5 total) of the SAME product
        CartItem::create([
            'user_id' => $buyer1->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'selected_size' => 'M',
            'selected_color' => 'Navy',
        ]);
        CartItem::create([
            'user_id' => $buyer1->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'selected_size' => 'L',
            'selected_color' => 'Black',
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::sequence()
                ->push(['id' => 'order_cart_multi_1', 'amount' => 125000, 'currency' => 'INR'], 200)
                ->push(['id' => 'order_cart_excess', 'amount' => 150000, 'currency' => 'INR'], 200),
            'https://api.razorpay.com/v1/payments/pay_cart_multi_ok' => Http::response([
                'id' => 'pay_cart_multi_ok',
                'order_id' => 'order_cart_multi_1',
                'amount' => 125000,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ], 200),
        ]);

        $checkoutRes = $this->actingAs($buyer1)->postJson(route('payment.createCartOrder'), [
            'buyer_name' => 'Buyer One',
            'buyer_phone' => '9876543210',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
        ])->assertOk();

        $paymentId = (int) $checkoutRes->json('payment_id');
        $orders = Order::where('gateway_payment_id', 'order_cart_multi_1')->orderBy('id')->get();
        $this->assertCount(2, $orders);

        // Concurrent direct purchase by buyer2 (and second checkout by buyer1) must be blocked (409)
        $this->actingAs($buyer2)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Buyer Two',
            'buyer_phone' => '9876541111',
            'house_no' => 'H2',
            'road_area' => 'R2',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 1,
        ])->assertStatus(409);

        $this->actingAs($buyer1)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Buyer One',
            'buyer_phone' => '9876543210',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 1,
        ])->assertStatus(409);

        // Capture checkout: both orders settled, stock reaches 0 cleanly without negative/double deduction
        $sig = hash_hmac('sha256', 'order_cart_multi_1|pay_cart_multi_ok', 'rzp_test_secret_456');
        $this->actingAs($buyer1)->post(route('payment.verify'), [
            'payment_id' => $paymentId,
            'razorpay_order_id' => 'order_cart_multi_1',
            'razorpay_payment_id' => 'pay_cart_multi_ok',
            'razorpay_signature' => $sig,
        ])->assertRedirect(route('payment.success', ['payment_id' => $paymentId]));

        $this->assertEquals(0, $product->fresh()->stock_quantity);
        $this->assertFalse((bool) $product->fresh()->is_available);
        $this->assertEquals('out_of_stock', $product->fresh()->availability_status);
        $this->assertEquals(0, CartItem::where('user_id', $buyer1->id)->count());
        foreach ($orders as $ord) {
            $this->assertEquals('paid', $ord->fresh()->payment_status);
        }

        // Duplicate verify AND late payment.captured webhook must NEVER deduct stock twice or go negative
        $this->actingAs($buyer1)->post(route('payment.verify'), [
            'payment_id' => $paymentId,
            'razorpay_order_id' => 'order_cart_multi_1',
            'razorpay_payment_id' => 'pay_cart_multi_ok',
            'razorpay_signature' => $sig,
        ])->assertRedirect(route('payment.success', ['payment_id' => $paymentId]));

        $dupCapBody = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_cart_multi_ok',
                'order_id' => 'order_cart_multi_1',
                'amount' => 125000,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ]]],
        ]);
        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $dupCapBody, 'whsec_test_789'),
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_cart_multi_dup_cap',
        ], $dupCapBody)->assertOk();

        $this->assertEquals(0, $product->fresh()->stock_quantity);
    }

    public function test_payment_failed_webhook_rejects_mismatches_and_never_downgrades_settled_payments(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        [$otherOrd, $otherPay] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_other_owner_01');
        $otherPay->update(['razorpay_payment_id' => 'pay_already_used_99', 'status' => 'success']);

        [$order, $payment, $paise] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_fail_hard_01');

        $sendFailWebhook = function (array $payloadArr, ?string $eventId = null) {
            $body = json_encode($payloadArr);
            $headers = [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'whsec_test_789'),
            ];
            if ($eventId !== null) {
                $headers['HTTP_X_RAZORPAY_EVENT_ID'] = $eventId;
            }
            return $this->call('POST', route('razorpay.webhook'), [], [], [], $headers, $body);
        };

        // 1. Missing/invalid payment_id
        $sendFailWebhook([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => [
                'id' => 'invalid_pid',
                'order_id' => 'order_fail_hard_01',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'failed',
            ]]],
        ], 'evt_fail_bad_pid')->assertStatus(422)->assertJson(['status' => 'missing_payment_id']);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 2. Mismatched payment.entity.order_id even when order.entity.id matches local order
        $sendFailWebhook([
            'event' => 'payment.failed',
            'payload' => [
                'order' => ['entity' => ['id' => 'order_fail_hard_01']],
                'payment' => ['entity' => [
                    'id' => 'pay_fail_hard_1',
                    'order_id' => 'order_someone_else',
                    'amount' => $paise,
                    'currency' => 'INR',
                    'status' => 'failed',
                ]],
            ],
        ], 'evt_fail_bad_oid')->assertStatus(422)->assertJson(['status' => 'order_mismatch']);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 3. Invalid entity status (not 'failed')
        $sendFailWebhook([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_fail_hard_1',
                'order_id' => 'order_fail_hard_01',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'captured',
            ]]],
        ], 'evt_fail_bad_status')->assertStatus(422)->assertJson(['status' => 'payment_not_failed']);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 4. Amount mismatch
        $sendFailWebhook([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_fail_hard_1',
                'order_id' => 'order_fail_hard_01',
                'amount' => $paise - 100,
                'currency' => 'INR',
                'status' => 'failed',
            ]]],
        ], 'evt_fail_bad_amt')->assertStatus(422)->assertJson(['status' => 'amount_mismatch']);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 5. Currency mismatch
        $sendFailWebhook([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_fail_hard_1',
                'order_id' => 'order_fail_hard_01',
                'amount' => $paise,
                'currency' => 'USD',
                'status' => 'failed',
            ]]],
        ], 'evt_fail_bad_cur')->assertStatus(422)->assertJson(['status' => 'currency_mismatch']);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 6. Duplicate payment_id belonging to another Payment row
        $sendFailWebhook([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_already_used_99',
                'order_id' => 'order_fail_hard_01',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'failed',
            ]]],
        ], 'evt_fail_dup_pid')->assertStatus(422)->assertJson(['status' => 'duplicate_payment_id']);
        $this->assertEquals('pending', $payment->fresh()->status);

        // 7. Valid payment.failed succeeds and marks failed; duplicate webhook without header deduplicates safely
        $validFailPayload = [
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_fail_hard_valid',
                'order_id' => 'order_fail_hard_01',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'failed',
                'method' => 'card',
            ]]],
        ];
        $sendFailWebhook($validFailPayload)->assertOk()->assertJson(['status' => 'ok']);
        $this->assertEquals('failed', $payment->fresh()->status);
        $this->assertEquals('failed', $order->fresh()->payment_status);

        $sendFailWebhook($validFailPayload)->assertOk()->assertJson(['status' => 'duplicate_ignored']);

        // 8. Valid late payment.failed never downgrades a refunded payment/order
        [$refOrd, $refPay, $refPaise] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_refunded_lock_01');
        $refPay->update(['razorpay_payment_id' => 'pay_refunded_lock_1', 'status' => 'refunded']);
        $refOrd->update(['payment_status' => 'refunded', 'gateway_payment_id' => 'pay_refunded_lock_1']);

        $sendFailWebhook([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_refunded_lock_1',
                'order_id' => 'order_refunded_lock_01',
                'amount' => $refPaise,
                'currency' => 'INR',
                'status' => 'failed',
            ]]],
        ], 'evt_late_fail_refunded')->assertOk();
        $this->assertEquals('refunded', $refPay->fresh()->status);
        $this->assertEquals('refunded', $refOrd->fresh()->payment_status);
    }

    public function test_order_paid_webhook_pagination_dedup_ambiguity_and_incomplete_retry(): void
    {
        Mail::fake();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        $postOrderPaid = function (string $rzpOrderId, int $paise, string $eventId) {
            $body = json_encode([
                'event' => 'order.paid',
                'payload' => ['order' => ['entity' => [
                    'id' => $rzpOrderId,
                    'amount_paid' => $paise,
                    'currency' => 'INR',
                ]]],
            ]);
            return $this->call('POST', route('razorpay.webhook'), [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'whsec_test_789'),
                'HTTP_X_RAZORPAY_EVENT_ID' => $eventId,
            ], $body);
        };

        // 1. Multi-page pagination (>100 failed attempts on page 1, valid captured payment on page 2)
        [$oPage, $pPage, $paisePage] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_paginated_01');
        $failedPage1 = [];
        for ($i = 1; $i <= 100; $i++) {
            $failedPage1[] = [
                'id' => "pay_failed_p1_{$i}",
                'order_id' => 'order_paginated_01',
                'amount' => $paisePage,
                'currency' => 'INR',
                'status' => 'failed',
            ];
        }
        $page2Items = [
            ['id' => 'pay_failed_p2_1', 'order_id' => 'order_paginated_01', 'amount' => $paisePage, 'currency' => 'INR', 'status' => 'failed'],
            ['id' => 'pay_cap_page2_real', 'order_id' => 'order_paginated_01', 'amount' => $paisePage, 'currency' => 'INR', 'status' => 'captured', 'method' => 'netbanking'],
        ];

        // 2. Cursor shift duplicate of the SAME captured payment across page 1 tail and page 2 head
        [$oDedup, $pDedup, $paiseDedup] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_paginated_dedup');
        $dedupPage1 = [];
        for ($i = 1; $i <= 99; $i++) {
            $dedupPage1[] = ['id' => "pay_d_fail_{$i}", 'order_id' => 'order_paginated_dedup', 'amount' => $paiseDedup, 'currency' => 'INR', 'status' => 'failed'];
        }
        $capDupItem = ['id' => 'pay_cap_cursor_dup', 'order_id' => 'order_paginated_dedup', 'amount' => $paiseDedup, 'currency' => 'INR', 'status' => 'captured', 'method' => 'upi'];
        $dedupPage1[] = $capDupItem;
        $dedupPage2 = [$capDupItem];

        // 3. Ambiguous multiple distinct captured payments across pages
        [$oAmb, $pAmb, $paiseAmb] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_paginated_ambig');
        $ambPage1 = array_fill(0, 99, ['id' => 'pay_a_fail', 'order_id' => 'order_paginated_ambig', 'amount' => $paiseAmb, 'currency' => 'INR', 'status' => 'failed']);
        $ambPage1[] = ['id' => 'pay_amb_cap_1', 'order_id' => 'order_paginated_ambig', 'amount' => $paiseAmb, 'currency' => 'INR', 'status' => 'captured', 'method' => 'upi'];
        $ambPage2 = [['id' => 'pay_amb_cap_2', 'order_id' => 'order_paginated_ambig', 'amount' => $paiseAmb, 'currency' => 'INR', 'status' => 'captured', 'method' => 'card']];

        // 4. Incomplete result (count > returned items) -> 503 retry, then clean retry succeeds
        [$oInc, $pInc, $paiseInc] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_paginated_inc');

        // 5. Hitting max pagination page cap (5 full pages of 100 failed payments) -> 503 reconciliation_required_retry
        [$oCap, $pCap, $paiseCap] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_paginated_maxpg');
        $fullFailedPage = [];
        for ($i = 1; $i <= 100; $i++) {
            $fullFailedPage[] = ['id' => "pay_maxpg_{$i}", 'order_id' => 'order_paginated_maxpg', 'amount' => $paiseCap, 'currency' => 'INR', 'status' => 'failed'];
        }

        Http::fake([
            'https://api.razorpay.com/v1/orders/order_paginated_01/payments*' => Http::sequence()
                ->push(['count' => 100, 'items' => $failedPage1], 200)
                ->push(['count' => 2, 'items' => $page2Items], 200),
            'https://api.razorpay.com/v1/orders/order_paginated_dedup/payments*' => Http::sequence()
                ->push(['count' => 100, 'items' => $dedupPage1], 200)
                ->push(['count' => 1, 'items' => $dedupPage2], 200),
            'https://api.razorpay.com/v1/orders/order_paginated_ambig/payments*' => Http::sequence()
                ->push(['count' => 100, 'items' => $ambPage1], 200)
                ->push(['count' => 1, 'items' => $ambPage2], 200),
            'https://api.razorpay.com/v1/orders/order_paginated_inc/payments*' => Http::sequence()
                ->push(['count' => 25, 'items' => [
                    ['id' => 'pay_inc_only', 'order_id' => 'order_paginated_inc', 'amount' => $paiseInc, 'currency' => 'INR', 'status' => 'captured', 'method' => 'upi'],
                ]], 200)
                ->push(['count' => 1, 'items' => [
                    ['id' => 'pay_inc_only', 'order_id' => 'order_paginated_inc', 'amount' => $paiseInc, 'currency' => 'INR', 'status' => 'captured', 'method' => 'upi'],
                ]], 200),
            'https://api.razorpay.com/v1/orders/order_paginated_maxpg/payments*' => Http::sequence()
                ->push(['count' => 100, 'items' => $fullFailedPage], 200)
                ->push(['count' => 100, 'items' => $fullFailedPage], 200)
                ->push(['count' => 100, 'items' => $fullFailedPage], 200)
                ->push(['count' => 100, 'items' => $fullFailedPage], 200)
                ->push(['count' => 100, 'items' => $fullFailedPage], 200),
        ]);

        // Assert Case 1
        $postOrderPaid('order_paginated_01', $paisePage, 'evt_pg_ok_1')->assertOk()->assertJson(['status' => 'ok']);
        $this->assertEquals('success', $pPage->fresh()->status);
        $this->assertEquals('pay_cap_page2_real', $pPage->fresh()->razorpay_payment_id);
        $this->assertEquals('paid', $oPage->fresh()->payment_status);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'order_paginated_01/payments') && str_contains($req->url(), 'skip=100') && str_contains($req->url(), 'count=100'));

        // Assert Case 2
        $postOrderPaid('order_paginated_dedup', $paiseDedup, 'evt_pg_dedup_1')->assertOk()->assertJson(['status' => 'ok']);
        $this->assertEquals('success', $pDedup->fresh()->status);
        $this->assertEquals('pay_cap_cursor_dup', $pDedup->fresh()->razorpay_payment_id);

        // Assert Case 3 (ambiguous captured payments -> reconciliation required, payment stays pending)
        $postOrderPaid('order_paginated_ambig', $paiseAmb, 'evt_pg_ambig_1')
            ->assertStatus(422)
            ->assertJson(['status' => 'ambiguous_payments_reconciliation_required', 'reconciliation_required' => true]);
        $this->assertEquals('pending', $pAmb->fresh()->status);

        // Assert Case 4 (incomplete -> 503 retry, then clean retry with same event ID -> 200 ok)
        $postOrderPaid('order_paginated_inc', $paiseInc, 'evt_pg_inc_1')
            ->assertStatus(503)
            ->assertJson(['status' => 'reconciliation_required_retry']);
        $this->assertEquals('pending', $pInc->fresh()->status);
        $this->assertDatabaseHas('webhook_events', [
            'event_id' => 'evt_pg_inc_1',
            'status' => 'failed_transient',
        ]);

        $postOrderPaid('order_paginated_inc', $paiseInc, 'evt_pg_inc_1')->assertOk()->assertJson(['status' => 'ok']);
        $this->assertEquals('success', $pInc->fresh()->status);

        // Assert Case 5 (max pagination pages truncated -> 503 reconciliation_required_retry)
        $postOrderPaid('order_paginated_maxpg', $paiseCap, 'evt_pg_maxpg_1')
            ->assertStatus(503)
            ->assertJson(['status' => 'reconciliation_required_retry']);
        $this->assertEquals('pending', $pCap->fresh()->status);
    }

    public function test_refund_webhook_event_ordering_never_downgrades_completed_or_failed_refunds(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();

        $postRefundWebhook = function (string $event, string $refundId, string $payId, string $status, string $eventId) {
            $body = json_encode([
                'event' => $event,
                'payload' => ['refund' => ['entity' => [
                    'id' => $refundId,
                    'payment_id' => $payId,
                    'status' => $status,
                ]]],
            ]);
            return $this->call('POST', route('razorpay.webhook'), [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'whsec_test_789'),
                'HTTP_X_RAZORPAY_EVENT_ID' => $eventId,
            ], $body);
        };

        // Track A: refund.created -> refund.processed -> delayed refund.created -> delayed refund.failed
        [$ordA, $payA] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_seq_a');
        $payA->update(['razorpay_payment_id' => 'pay_rfnd_seq_a', 'status' => 'success']);
        $ordA->update(['payment_status' => 'refund_initiated', 'gateway_payment_id' => 'pay_rfnd_seq_a']);

        $refundA = PaymentRefund::create([
            'payment_id' => $payA->id,
            'order_id' => $ordA->id,
            'razorpay_refund_id' => 'rfnd_seq_a',
            'razorpay_payment_id' => 'pay_rfnd_seq_a',
            'amount' => (float) $ordA->total_amount,
            'status' => 'pending',
        ]);

        $postRefundWebhook('refund.created', 'rfnd_seq_a', 'pay_rfnd_seq_a', 'pending', 'evt_rfnd_a_created')->assertOk();
        $this->assertEquals('pending', $refundA->fresh()->status);
        $this->assertEquals('refund_initiated', $ordA->fresh()->payment_status);

        $postRefundWebhook('refund.processed', 'rfnd_seq_a', 'pay_rfnd_seq_a', 'processed', 'evt_rfnd_a_proc')->assertOk();
        $this->assertEquals('processed', $refundA->fresh()->status);
        $this->assertEquals('refunded', $ordA->fresh()->payment_status);
        $this->assertEquals('refunded', $payA->fresh()->status);

        // Delayed earlier/failure events must NOT downgrade processed refund
        $postRefundWebhook('refund.created', 'rfnd_seq_a', 'pay_rfnd_seq_a', 'pending', 'evt_rfnd_a_late_created')->assertOk();
        $postRefundWebhook('refund.failed', 'rfnd_seq_a', 'pay_rfnd_seq_a', 'failed', 'evt_rfnd_a_late_failed')->assertOk();
        $this->assertEquals('processed', $refundA->fresh()->status);
        $this->assertEquals('refunded', $ordA->fresh()->payment_status);
        $this->assertEquals('refunded', $payA->fresh()->status);

        // Track B: refund.failed -> delayed refund.created must NOT revert 'failed' back to 'pending'
        [$ordB, $payB] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_seq_b');
        $payB->update(['razorpay_payment_id' => 'pay_rfnd_seq_b', 'status' => 'success']);
        $ordB->update(['payment_status' => 'refund_initiated', 'gateway_payment_id' => 'pay_rfnd_seq_b']);

        $refundB = PaymentRefund::create([
            'payment_id' => $payB->id,
            'order_id' => $ordB->id,
            'razorpay_refund_id' => 'rfnd_seq_b',
            'razorpay_payment_id' => 'pay_rfnd_seq_b',
            'amount' => (float) $ordB->total_amount,
            'status' => 'pending',
        ]);

        $postRefundWebhook('refund.failed', 'rfnd_seq_b', 'pay_rfnd_seq_b', 'failed', 'evt_rfnd_b_fail')->assertOk();
        $this->assertEquals('failed', $refundB->fresh()->status);
        $this->assertEquals('refund_failed', $ordB->fresh()->payment_status);

        $postRefundWebhook('refund.created', 'rfnd_seq_b', 'pay_rfnd_seq_b', 'pending', 'evt_rfnd_b_late_created')->assertOk();
        $this->assertEquals('failed', $refundB->fresh()->status);
        $this->assertEquals('refund_failed', $ordB->fresh()->payment_status);
    }

    public function test_late_captured_webhook_after_ttl_expiry_and_insufficient_stock_refund_fallback(): void
    {
        Mail::fake();
        $user1 = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $user2 = User::create([
            'name' => 'Active Buyer',
            'email' => 'active.buyer2@example.com',
            'phone' => '9876542222',
            'password' => bcrypt('Secret@123'),
            'role' => 'consumer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update([
            'price' => 300,
            'old_price' => 350,
            'stock_quantity' => 4,
            'is_available' => true,
            'availability_status' => 'available',
        ]);

        // User 1 creates an order for qty 3 that expires after 10 minutes
        [$expiredOrder, $expiredPayment, $expiredPaise] = $this->createPendingOrderAndPayment($user1, $product, 3, 'order_exp_wh_01');
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $expiredOrder->id)->update(['created_at' => now()->subMinutes(15)]);
        \Illuminate\Support\Facades\DB::table('payments')->where('id', $expiredPayment->id)->update(['created_at' => now()->subMinutes(15)]);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response(['id' => 'order_active_u2_wh', 'amount' => 90000, 'currency' => 'INR'], 200),
            'https://api.razorpay.com/v1/payments/pay_late_wh_u1' => Http::response([
                'id' => 'pay_late_wh_u1',
                'order_id' => 'order_exp_wh_01',
                'amount' => $expiredPaise,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_late_wh_u1/refund' => Http::response([
                'id' => 'rfnd_late_wh_u1',
                'payment_id' => 'pay_late_wh_u1',
                'amount' => $expiredPaise,
                'status' => 'processed',
            ], 200),
        ]);

        // User 2 claims 3 units under the expired reservation's freed stock
        $this->actingAs($user2)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Active Buyer',
            'buyer_phone' => '9876542222',
            'house_no' => 'H2',
            'road_area' => 'R2',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 3,
        ])->assertOk();

        // Late payment.captured webhook arrives for User 1 -> must NOT steal User 2's stock or go negative!
        $capBody = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_late_wh_u1',
                'order_id' => 'order_exp_wh_01',
                'amount' => $expiredPaise,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ]]],
        ]);
        $sig = hash_hmac('sha256', $capBody, 'whsec_test_789');

        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $sig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_late_wh_cap_1',
        ], $capBody)->assertOk();

        $this->assertEquals(4, $product->fresh()->stock_quantity);
        $this->assertEquals('cancelled', $expiredOrder->fresh()->order_status);
        $this->assertEquals('refunded', $expiredOrder->fresh()->payment_status);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $expiredOrder->id,
            'razorpay_refund_id' => 'rfnd_late_wh_u1',
            'status' => 'processed',
        ]);

        // Duplicate delivery of the same late capture event returns duplicate_ignored and stays untouched
        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $sig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_late_wh_cap_1',
        ], $capBody)->assertOk()->assertJson(['status' => 'duplicate_ignored']);
        $this->assertEquals(4, $product->fresh()->stock_quantity);
    }

    public function test_refund_idempotency_race_claim_lock_and_null_refund_id_recovery(): void
    {
        Mail::fake();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 20, 'is_available' => true, 'availability_status' => 'available']);

        // 1. Active 'initiating' claim lock prevents concurrent duplicate Razorpay refund API call & enforces DB unique lock
        [$ordLock, $payLock] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_lock_1');
        $payLock->update(['razorpay_payment_id' => 'pay_rfnd_lock_1', 'status' => 'success']);
        $ordLock->update(['payment_status' => 'paid', 'gateway_payment_id' => 'pay_rfnd_lock_1']);

        PaymentRefund::create([
            'payment_id' => $payLock->id,
            'order_id' => $ordLock->id,
            'active_lock_key' => "order:{$ordLock->id}",
            'razorpay_refund_id' => null,
            'razorpay_payment_id' => 'pay_rfnd_lock_1',
            'amount' => (float) $ordLock->total_amount,
            'status' => 'initiating',
            'reason' => 'Worker 1 active',
        ]);

        // DB unique constraint blocks duplicate concurrent active claim insert for same order
        $this->expectException(\Illuminate\Database\QueryException::class);
        try {
            PaymentRefund::create([
                'payment_id' => $payLock->id,
                'order_id' => $ordLock->id,
                'active_lock_key' => "order:{$ordLock->id}",
                'razorpay_refund_id' => null,
                'razorpay_payment_id' => 'pay_rfnd_lock_1',
                'amount' => (float) $ordLock->total_amount,
                'status' => 'initiating',
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            // Also verify processRefundForOrder halts with ZERO HTTP calls while active claim holds lock
            Http::fake();
            \App\Http\Controllers\BuyController::processRefundForOrder($ordLock, 'Worker 2 concurrent');
            Http::assertNothingSent();
            throw $e;
        }
    }

    public function test_null_refund_id_transient_failure_is_recoverable_without_duplicate_refund(): void
    {
        Mail::fake();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 20, 'is_available' => true, 'availability_status' => 'available']);

        // Scenario A: POST /refund times out AFTER Razorpay created rfnd_adopted_01 -> retry looks up /refunds and adopts it without calling POST /refund again
        [$ordAdopt, $payAdopt, $paiseAdopt] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_adopt_1');
        $payAdopt->update(['razorpay_payment_id' => 'pay_rfnd_adopt_1', 'status' => 'success']);
        $ordAdopt->update(['payment_status' => 'paid', 'gateway_payment_id' => 'pay_rfnd_adopt_1']);

        // Scenario B: POST /refund returns 503 -> failed_transient with null ID -> retry finds empty /refunds and creates refund cleanly once
        [$ordRetry, $payRetry, $paiseRetry] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_retry_2');
        $payRetry->update(['razorpay_payment_id' => 'pay_rfnd_retry_2', 'status' => 'success']);
        $ordRetry->update(['payment_status' => 'paid', 'gateway_payment_id' => 'pay_rfnd_retry_2']);

        // Scenario C: Stuck active pending refund with rfnd_* polled by payments:reconcile -> resolves to processed
        [$ordPoll, $payPoll] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_poll_3');
        $payPoll->update(['razorpay_payment_id' => 'pay_rfnd_poll_3', 'status' => 'success']);
        $ordPoll->update(['payment_status' => 'refund_initiated', 'gateway_payment_id' => 'pay_rfnd_poll_3']);
        PaymentRefund::create([
            'payment_id' => $payPoll->id,
            'order_id' => $ordPoll->id,
            'active_lock_key' => "order:{$ordPoll->id}",
            'razorpay_refund_id' => 'rfnd_poll_03',
            'razorpay_payment_id' => 'pay_rfnd_poll_3',
            'amount' => (float) $ordPoll->total_amount,
            'status' => 'pending',
        ]);

        $adoptPostAttempts = 0;

        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_rfnd_adopt_1/refund' => function () use (&$adoptPostAttempts) {
                $adoptPostAttempts++;
                throw new ConnectionException('Read timeout after Razorpay accepted refund');
            },
            'https://api.razorpay.com/v1/payments/pay_rfnd_adopt_1/refunds*' => Http::response([
                'items' => [[
                    'id' => 'rfnd_adopted_01',
                    'payment_id' => 'pay_rfnd_adopt_1',
                    'amount' => $paiseAdopt,
                    'status' => 'processed',
                    'notes' => ['order_number' => $ordAdopt->order_number],
                ]],
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_rfnd_retry_2/refund' => Http::sequence()
                ->push(['error' => 'gateway unavailable'], 503)
                ->push([
                    'id' => 'rfnd_created_on_retry_02',
                    'payment_id' => 'pay_rfnd_retry_2',
                    'amount' => $paiseRetry,
                    'status' => 'processed',
                ], 200),
            'https://api.razorpay.com/v1/payments/pay_rfnd_retry_2/refunds*' => Http::response(['items' => []], 200),
            'https://api.razorpay.com/v1/refunds/rfnd_poll_03' => Http::response([
                'id' => 'rfnd_poll_03',
                'payment_id' => 'pay_rfnd_poll_3',
                'status' => 'processed',
            ], 200),
        ]);

        // First cancel calls trigger transient failure (no stuck 'pending' null-ID record!)
        $this->actingAs($consumer)->post(route('orders.cancel', $ordAdopt->order_number))->assertRedirect();
        $this->actingAs($consumer)->post(route('orders.cancel', $ordRetry->order_number))->assertRedirect();

        $this->assertEquals('refund_initiated', $ordAdopt->fresh()->payment_status);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $ordAdopt->id,
            'razorpay_refund_id' => null,
            'status' => 'failed_transient',
        ]);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $ordRetry->id,
            'razorpay_refund_id' => null,
            'status' => 'failed_transient',
        ]);

        // Reconciliation recovers both null-ID failed_transient rows and resolves active rfnd_poll_03
        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertEquals('refunded', $ordAdopt->fresh()->payment_status);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $ordAdopt->id,
            'razorpay_refund_id' => 'rfnd_adopted_01',
            'status' => 'processed',
        ]);

        $this->assertEquals('refunded', $ordRetry->fresh()->payment_status);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $ordRetry->id,
            'razorpay_refund_id' => 'rfnd_created_on_retry_02',
            'status' => 'processed',
        ]);

        $this->assertEquals('refunded', $ordPoll->fresh()->payment_status);
        $this->assertEquals('refunded', $payPoll->fresh()->status);

        // Adopt path must have attempted POST /refund ONLY once total (initial timeout; never duplicated on retry!)
        $this->assertEquals(1, $adoptPostAttempts);
        Http::assertSentCount(5);

        // Calling processRefundForOrder again after processed is a strict no-op
        \App\Http\Controllers\BuyController::processRefundForOrder($ordAdopt->fresh(), 'Duplicate call');
        \App\Http\Controllers\BuyController::processRefundForOrder($ordRetry->fresh(), 'Duplicate call');
        Http::assertSentCount(5);
    }

    public function test_admin_order_status_enforces_payment_stock_and_refund_rules(): void
    {
        Mail::fake();
        $admin = User::where('email', 'admin@infobazaar.test')->firstOrFail();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        // 1. Unpaid order: admin CANNOT flip payment_status to paid or advance fulfillment statuses
        [$unpaidOrder, $unpaidPay] = $this->createPendingOrderAndPayment($consumer, $product, 2, 'order_admin_unpaid');

        $this->actingAs($admin)->putJson(route('admin.orders.update', $unpaidOrder), [
            'order_status' => 'pending',
            'payment_status' => 'paid',
        ])->assertStatus(422);
        $this->assertEquals('pending', $unpaidOrder->fresh()->payment_status);
        $this->assertEquals('pending', $unpaidPay->fresh()->status);
        $this->assertEquals(10, $product->fresh()->stock_quantity);

        foreach (['confirmed', 'dispatched', 'delivered', 'completed'] as $blockedStatus) {
            $this->actingAs($admin)->putJson(route('admin.orders.update', $unpaidOrder), [
                'order_status' => $blockedStatus,
            ])->assertStatus(422);
            $this->assertEquals('pending', $unpaidOrder->fresh()->order_status);
        }

        // 2. Genuinely paid order: admin CAN progress to delivered, CANNOT overwrite payment_status, CANNOT revert delivered
        [$paidOrder, $paidPay] = $this->createPendingOrderAndPayment($consumer, $product, 2, 'order_admin_paid_1');
        $paidPay->update(['razorpay_payment_id' => 'pay_admin_paid_1', 'status' => 'success']);
        $paidOrder->update(['payment_status' => 'paid', 'gateway_payment_id' => 'pay_admin_paid_1']);
        $product->decrement('stock_quantity', 2); // stock now 8

        $this->actingAs($admin)->put(route('admin.orders.update', $paidOrder), [
            'order_status' => 'delivered',
        ])->assertRedirect();
        $this->assertEquals('delivered', $paidOrder->fresh()->order_status);
        $this->assertNotNull($paidOrder->fresh()->delivered_at);

        // Cannot downgrade payment_status or un-deliver/cancel a delivered order
        $this->actingAs($admin)->putJson(route('admin.orders.update', $paidOrder), [
            'order_status' => 'delivered',
            'payment_status' => 'pending',
        ])->assertStatus(422);
        $this->actingAs($admin)->putJson(route('admin.orders.update', $paidOrder), [
            'order_status' => 'cancelled',
        ])->assertStatus(422);
        $this->assertEquals('delivered', $paidOrder->fresh()->order_status);
        $this->assertEquals('paid', $paidOrder->fresh()->payment_status);

        // 3. Admin cancelling a non-delivered paid order MUST restore stock and initiate Razorpay refund
        [$cancelOrd, $cancelPay, $cancelPaise] = $this->createPendingOrderAndPayment($consumer, $product, 3, 'order_admin_cancel_1');
        $cancelPay->update(['razorpay_payment_id' => 'pay_admin_cancel_1', 'status' => 'success']);
        $cancelOrd->update(['payment_status' => 'paid', 'gateway_payment_id' => 'pay_admin_cancel_1']);
        $product->decrement('stock_quantity', 3); // stock now 5

        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_admin_cancel_1/refund' => Http::response([
                'id' => 'rfnd_admin_cancel_1',
                'payment_id' => 'pay_admin_cancel_1',
                'amount' => $cancelPaise,
                'status' => 'processed',
            ], 200),
        ]);

        $this->actingAs($admin)->put(route('admin.orders.update', $cancelOrd), [
            'order_status' => 'cancelled',
        ])->assertRedirect();

        $this->assertEquals('cancelled', $cancelOrd->fresh()->order_status);
        $this->assertEquals('refunded', $cancelOrd->fresh()->payment_status);
        $this->assertEquals(8, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $cancelOrd->id,
            'razorpay_refund_id' => 'rfnd_admin_cancel_1',
            'status' => 'processed',
        ]);

        // Cancelled order cannot be reopened by admin
        $this->actingAs($admin)->putJson(route('admin.orders.update', $cancelOrd), [
            'order_status' => 'confirmed',
        ])->assertStatus(422);
        $this->assertEquals('cancelled', $cancelOrd->fresh()->order_status);
    }

    public function test_reconcile_pagination_over_ten_attempts_no_false_failure_and_backlog_chunking(): void
    {
        Mail::fake();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 20, 'is_available' => true, 'availability_status' => 'available']);

        // 1. Over 100 attempts (100 failed on page 1 + captured #101 on page 2) -> settles cleanly without false failure
        [$oPage, $pPage, $paisePage] = $this->createPendingOrderAndPayment($consumer, $product, 2, 'order_rec_pg_01');
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $oPage->id)->update(['created_at' => now()->subMinutes(15)]);
        \Illuminate\Support\Facades\DB::table('payments')->where('id', $pPage->id)->update(['created_at' => now()->subMinutes(15)]);

        $failedPage1 = [];
        for ($i = 1; $i <= 100; $i++) {
            $failedPage1[] = ['id' => "pay_rec_fail_{$i}", 'order_id' => 'order_rec_pg_01', 'amount' => $paisePage, 'currency' => 'INR', 'status' => 'failed'];
        }
        $page2Captured = [
            ['id' => 'pay_rec_cap_101', 'order_id' => 'order_rec_pg_01', 'amount' => $paisePage, 'currency' => 'INR', 'status' => 'captured', 'method' => 'upi'],
        ];

        // 2. Truncated/incomplete failed page (count=20 > items=10) -> must NOT falsely mark 'failed'!
        [$oTrunc, $pTrunc, $paiseTrunc] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rec_trunc_01');
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $oTrunc->id)->update(['created_at' => now()->subMinutes(15)]);
        \Illuminate\Support\Facades\DB::table('payments')->where('id', $pTrunc->id)->update(['created_at' => now()->subMinutes(15)]);
        $truncItems = [];
        for ($i = 1; $i <= 10; $i++) {
            $truncItems[] = ['id' => "pay_trunc_{$i}", 'order_id' => 'order_rec_trunc_01', 'amount' => $paiseTrunc, 'currency' => 'INR', 'status' => 'failed'];
        }

        // 3. Complete multi-page list where ALL 102 attempts truly failed -> marks 'failed'
        [$oAllFail, $pAllFail, $paiseFail] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rec_fail_01');
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $oAllFail->id)->update(['created_at' => now()->subMinutes(15)]);
        \Illuminate\Support\Facades\DB::table('payments')->where('id', $pAllFail->id)->update(['created_at' => now()->subMinutes(15)]);
        $allFailP1 = [];
        for ($i = 1; $i <= 100; $i++) {
            $allFailP1[] = ['id' => "pay_af1_{$i}", 'order_id' => 'order_rec_fail_01', 'amount' => $paiseFail, 'currency' => 'INR', 'status' => 'failed'];
        }
        $allFailP2 = [
            ['id' => 'pay_af2_101', 'order_id' => 'order_rec_fail_01', 'amount' => $paiseFail, 'currency' => 'INR', 'status' => 'failed'],
            ['id' => 'pay_af2_102', 'order_id' => 'order_rec_fail_01', 'amount' => $paiseFail, 'currency' => 'INR', 'status' => 'failed'],
        ];

        // 4. Create 102 unresolved authorized backlog rows BEFORE row #103 -> chunkById must still reach #103!
        $past = now()->subMinutes(15);
        for ($k = 1; $k <= 102; $k++) {
            $ordId = \Illuminate\Support\Facades\DB::table('orders')->insertGetId([
                'order_number' => "ORD-STARVE-{$k}",
                'product_id' => $product->id,
                'user_id' => $consumer->id,
                'buyer_name' => 'Backlog Buyer',
                'buyer_phone' => '9876543210',
                'buyer_email' => 'consumer@infobazaar.test',
                'shipping_address' => 'Test Addr',
                'city' => 'Noida',
                'quantity' => 1,
                'unit_price' => (float) $product->price,
                'total_amount' => (float) $product->price,
                'payment_method' => 'razorpay',
                'payment_status' => 'pending',
                'order_status' => 'pending',
                'created_at' => $past,
                'updated_at' => $past,
            ]);
            \Illuminate\Support\Facades\DB::table('payments')->insert([
                'user_id' => $consumer->id,
                'order_id' => $ordId,
                'razorpay_order_id' => "order_starve_{$k}",
                'payment_method' => 'razorpay',
                'amount' => (float) $product->price,
                'status' => 'pending',
                'created_at' => $past,
                'updated_at' => $past,
            ]);
        }

        [$oAfterBacklog, $pAfterBacklog, $paiseBacklog] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_after_backlog_103');
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $oAfterBacklog->id)->update(['created_at' => $past]);
        \Illuminate\Support\Facades\DB::table('payments')->where('id', $pAfterBacklog->id)->update(['created_at' => $past]);

        Http::fake([
            'https://api.razorpay.com/v1/orders/order_rec_pg_01/payments*' => Http::sequence()
                ->push(['count' => 100, 'items' => $failedPage1], 200)
                ->push(['count' => 1, 'items' => $page2Captured], 200),
            'https://api.razorpay.com/v1/orders/order_rec_trunc_01/payments*' => Http::response([
                'count' => 20,
                'items' => $truncItems,
            ], 200),
            'https://api.razorpay.com/v1/orders/order_rec_fail_01/payments*' => Http::sequence()
                ->push(['count' => 100, 'items' => $allFailP1], 200)
                ->push(['count' => 2, 'items' => $allFailP2], 200),
            'https://api.razorpay.com/v1/orders/order_starve_*/payments*' => Http::response([
                'items' => [[
                    'id' => 'pay_auth_wait',
                    'status' => 'authorized',
                    'amount' => $paiseBacklog,
                    'currency' => 'INR',
                ]],
            ], 200),
            'https://api.razorpay.com/v1/orders/order_after_backlog_103/payments*' => Http::response([
                'items' => [[
                    'id' => 'pay_after_backlog_ok',
                    'order_id' => 'order_after_backlog_103',
                    'amount' => $paiseBacklog,
                    'currency' => 'INR',
                    'status' => 'captured',
                    'method' => 'upi',
                ]],
            ], 200),
        ]);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertEquals('success', $pPage->fresh()->status);
        $this->assertEquals('paid', $oPage->fresh()->payment_status);
        $this->assertEquals('pending', $pTrunc->fresh()->status);
        $this->assertEquals('failed', $pAllFail->fresh()->status);
        $this->assertEquals('failed', $oAllFail->fresh()->payment_status);
        $this->assertEquals('success', $pAfterBacklog->fresh()->status);
        $this->assertEquals('paid', $oAfterBacklog->fresh()->payment_status);
        $this->assertEquals(17, $product->fresh()->stock_quantity);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'order_rec_pg_01/payments') && str_contains($req->url(), 'skip=100'));
    }

    public function test_partial_cart_refund_webhook_does_not_mark_shared_payment_refunded_until_all_items_refunded(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $products = Product::approved()->nonRealEstate()->where('price', '>=', 100)->take(2)->get();
        $productA = $products[0];
        $productB = $products[1];
        $productA->update(['price' => 200, 'stock_quantity' => 5, 'is_available' => true, 'availability_status' => 'available']);
        $productB->update(['price' => 300, 'stock_quantity' => 5, 'is_available' => true, 'availability_status' => 'available']);

        $ordA = Order::create([
            'order_number' => 'ORD-PART-A',
            'product_id' => $productA->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Cart Buyer',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'shipping_address' => 'Test Addr',
            'city' => 'Noida',
            'quantity' => 1,
            'unit_price' => 200,
            'total_amount' => 200,
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'order_status' => 'pending',
            'gateway_payment_id' => 'pay_cart_shared_1',
        ]);
        $ordB = Order::create([
            'order_number' => 'ORD-PART-B',
            'product_id' => $productB->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Cart Buyer',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'shipping_address' => 'Test Addr',
            'city' => 'Noida',
            'quantity' => 1,
            'unit_price' => 300,
            'total_amount' => 300,
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
            'gateway_payment_id' => 'pay_cart_shared_1',
        ]);
        $sharedPayment = Payment::create([
            'user_id' => $consumer->id,
            'order_id' => $ordA->id,
            'razorpay_order_id' => 'order_cart_shared_1',
            'razorpay_payment_id' => 'pay_cart_shared_1',
            'payment_method' => 'upi',
            'amount' => 500,
            'status' => 'success',
        ]);

        PaymentRefund::create([
            'payment_id' => $sharedPayment->id,
            'order_id' => $ordA->id,
            'active_lock_key' => "order:{$ordA->id}",
            'razorpay_refund_id' => 'rfnd_part_a',
            'razorpay_payment_id' => 'pay_cart_shared_1',
            'amount' => 200,
            'status' => 'pending',
        ]);

        $postRefund = function (string $refundId, string $eventId) {
            $body = json_encode([
                'event' => 'refund.processed',
                'payload' => ['refund' => ['entity' => [
                    'id' => $refundId,
                    'payment_id' => 'pay_cart_shared_1',
                    'status' => 'processed',
                ]]],
            ]);
            return $this->call('POST', route('razorpay.webhook'), [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'whsec_test_789'),
                'HTTP_X_RAZORPAY_EVENT_ID' => $eventId,
            ], $body);
        };

        // 1. Only Order A refunded -> Order A becomes 'refunded', Order B stays 'paid', shared Payment MUST stay 'success'!
        $postRefund('rfnd_part_a', 'evt_part_a_ok')->assertOk();
        $this->assertEquals('refunded', $ordA->fresh()->payment_status);
        $this->assertEquals('paid', $ordB->fresh()->payment_status);
        $this->assertEquals('success', $sharedPayment->fresh()->status);

        // 2. When Order B is also refunded -> NOW entire shared Payment transitions to 'refunded'
        PaymentRefund::create([
            'payment_id' => $sharedPayment->id,
            'order_id' => $ordB->id,
            'active_lock_key' => "order:{$ordB->id}",
            'razorpay_refund_id' => 'rfnd_part_b',
            'razorpay_payment_id' => 'pay_cart_shared_1',
            'amount' => 300,
            'status' => 'pending',
        ]);
        $postRefund('rfnd_part_b', 'evt_part_b_ok')->assertOk();
        $this->assertEquals('refunded', $ordB->fresh()->payment_status);
        $this->assertEquals('refunded', $sharedPayment->fresh()->status);
    }

    public function test_reconcile_recovers_cancelled_order_orphaned_before_refund_record_creation(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();

        // Simulate post-cancel crash between DB commit (cancelled + refund_initiated) and PaymentRefund row creation
        [$crashOrder, $crashPayment, $crashPaise] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_cancel_crash_1');
        $crashPayment->update(['razorpay_payment_id' => 'pay_cancel_crash_1', 'status' => 'success']);
        $crashOrder->update([
            'payment_status' => 'refund_initiated',
            'order_status' => 'cancelled',
            'gateway_payment_id' => 'pay_cancel_crash_1',
        ]);
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $crashOrder->id)->update([
            'updated_at' => now()->subMinutes(5),
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_cancel_crash_1/refund' => Http::response([
                'id' => 'rfnd_crash_recovered_1',
                'payment_id' => 'pay_cancel_crash_1',
                'amount' => $crashPaise,
                'status' => 'processed',
            ], 200),
        ]);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertEquals('refunded', $crashOrder->fresh()->payment_status);
        $this->assertEquals('refunded', $crashPayment->fresh()->status);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $crashOrder->id,
            'razorpay_refund_id' => 'rfnd_crash_recovered_1',
            'status' => 'processed',
        ]);
    }

    public function test_info_unlock_razorpay_verification_webhook_and_reconciliation_recovery(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $unlockProducts = Product::approved()->nonRealEstate()->take(2)->get();
        $product = $unlockProducts[0];
        $product2 = $unlockProducts[1];
        $product->update(['info_unlock_price' => 150]);
        $product2->update(['info_unlock_price' => 150]);
        SiteSetting::setValue('payment_mode', 'razorpay', 'payment');

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::sequence()
                ->push(['id' => 'order_unlock_wh_1', 'amount' => 15000, 'currency' => 'INR'], 200)
                ->push(['id' => 'order_unlock_rec_2', 'amount' => 15000, 'currency' => 'INR'], 200),
            'https://api.razorpay.com/v1/payments/pay_unlock_503' => Http::response(['error' => 'upstream timeout'], 503),
            'https://api.razorpay.com/v1/payments/pay_unlock_wh_ok' => Http::response([
                'id' => 'pay_unlock_wh_ok',
                'order_id' => 'order_unlock_wh_1',
                'amount' => 15000,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ], 200),
            'https://api.razorpay.com/v1/orders/order_unlock_rec_2/payments*' => Http::response([
                'count' => 1,
                'items' => [[
                    'id' => 'pay_unlock_rec_ok',
                    'order_id' => 'order_unlock_rec_2',
                    'amount' => 15000,
                    'currency' => 'INR',
                    'status' => 'captured',
                    'method' => 'netbanking',
                ]],
            ], 200),
        ]);

        // 1. Initiate first Razorpay InfoUnlock
        $this->actingAs($consumer)->post(route('more-info.initiate', $product), [
            'buyer_name' => 'Unlock Buyer',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'buyer_requirement' => 'Need wholesale catalog details.',
        ])->assertRedirect();

        $unlock1 = InfoUnlock::where('gateway_order_id', 'order_unlock_wh_1')->firstOrFail();

        // Invalid signature MUST NOT overwrite InfoUnlock payment_status to 'failed' (stays 'pending')
        $this->actingAs($consumer)->post(route('payments.verify', $unlock1->transaction_ref), [
            'razorpay_order_id' => 'order_unlock_wh_1',
            'razorpay_payment_id' => 'pay_unlock_wh_ok',
            'razorpay_signature' => 'invalid_sig',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertEquals('pending', $unlock1->fresh()->payment_status);

        // API 503 during verify keeps unlock 'pending'
        $sig503 = hash_hmac('sha256', 'order_unlock_wh_1|pay_unlock_503', 'rzp_test_secret_456');
        $this->actingAs($consumer)->post(route('payments.verify', $unlock1->transaction_ref), [
            'razorpay_order_id' => 'order_unlock_wh_1',
            'razorpay_payment_id' => 'pay_unlock_503',
            'razorpay_signature' => $sig503,
        ])->assertRedirect();
        $this->assertEquals('pending', $unlock1->fresh()->payment_status);

        // Webhook payment.captured resolves InfoUnlock to 'paid' & late payment.failed cannot downgrade it
        $capBody = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_unlock_wh_ok',
                'order_id' => 'order_unlock_wh_1',
                'amount' => 15000,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ]]],
        ]);
        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $capBody, 'whsec_test_789'),
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_unlock_cap_1',
        ], $capBody)->assertOk()->assertJson(['status' => 'ok']);

        $this->assertEquals('paid', $unlock1->fresh()->payment_status);
        $this->assertEquals('pay_unlock_wh_ok', $unlock1->fresh()->gateway_payment_id);
        $this->assertNotNull($unlock1->fresh()->paid_at);

        $failBody = json_encode([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_unlock_wh_ok',
                'order_id' => 'order_unlock_wh_1',
                'amount' => 15000,
                'currency' => 'INR',
                'status' => 'failed',
            ]]],
        ]);
        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $failBody, 'whsec_test_789'),
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_unlock_late_fail',
        ], $failBody)->assertOk();
        $this->assertEquals('paid', $unlock1->fresh()->payment_status);

        // 2. Initiate second InfoUnlock (on second listing) older than 5 mins -> payments:reconcile settles it to 'paid'
        $this->actingAs($consumer)->post(route('more-info.initiate', $product2), [
            'buyer_name' => 'Unlock Buyer 2',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'buyer_requirement' => 'Need pricing list.',
        ])->assertRedirect();

        $unlock2 = InfoUnlock::where('gateway_order_id', 'order_unlock_rec_2')->firstOrFail();
        \Illuminate\Support\Facades\DB::table('info_unlocks')->where('id', $unlock2->id)->update([
            'created_at' => now()->subMinutes(10),
        ]);

        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertEquals('paid', $unlock2->fresh()->payment_status);
        $this->assertEquals('pay_unlock_rec_ok', $unlock2->fresh()->gateway_payment_id);
    }

    public function test_order_creation_handles_http_connection_exceptions_and_logs_orphan_rollbacks(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['price' => 250, 'stock_quantity' => 5, 'is_available' => true, 'availability_status' => 'available']);
        SiteSetting::setValue('payment_mode', 'razorpay', 'payment');

        // 1. Network exceptions on /v1/orders return clean 502 JSON / redirect error (no 500 crashes)
        // 2. Call #4 returns 200 after simulating price drift so local DB transaction rolls back & logs orphan alert
        $orderApiCall = 0;
        Http::fake([
            'https://api.razorpay.com/v1/orders' => function () use (&$orderApiCall, $product) {
                $orderApiCall++;
                if ($orderApiCall <= 3) {
                    throw new ConnectionException('DNS resolution timeout');
                }
                $product->update(['price' => 300]);
                return Http::response(['id' => 'order_orphan_race_1', 'amount' => 25000, 'currency' => 'INR'], 200);
            },
        ]);

        $this->actingAs($consumer)->postJson(route('payment.createOrder', $product), [
            'buyer_name' => 'Net Buyer',
            'buyer_phone' => '9876543210',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
            'quantity' => 1,
        ])->assertStatus(502)->assertJsonStructure(['message']);

        CartItem::create([
            'user_id' => $consumer->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
        $this->actingAs($consumer)->postJson(route('payment.createCartOrder'), [
            'buyer_name' => 'Net Buyer',
            'buyer_phone' => '9876543210',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
        ])->assertStatus(502)->assertJsonStructure(['message']);

        $this->actingAs($consumer)->post(route('more-info.initiate', $product), [
            'buyer_name' => 'Net Unlock',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'buyer_requirement' => 'Testing connection timeout handling.',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertEquals(0, Order::count());
        $this->assertEquals(0, Payment::count());
        $this->assertEquals(0, InfoUnlock::count());

        // 2. Race rollback after Razorpay order API succeeds logs structured orphan warning & leaves zero dangling local rows
        Log::spy();

        $this->actingAs($consumer)->postJson(route('payment.createCartOrder'), [
            'buyer_name' => 'Race Buyer',
            'buyer_phone' => '9876543210',
            'house_no' => 'H1',
            'road_area' => 'R1',
            'pincode' => '201301',
            'subdistrict' => 'Dadri',
            'district' => 'Noida',
        ])->assertStatus(409);

        $this->assertEquals(0, Order::count());
        $this->assertEquals(0, Payment::count());
        Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx = []) =>
            str_contains($msg, 'Orphan Razorpay cart order rolled back locally')
            && ($ctx['razorpay_order_id'] ?? null) === 'order_orphan_race_1'
        );
    }

    public function test_oversell_refund_displays_refund_status_on_success_page_instead_of_false_order_confirmation(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $products = Product::approved()->nonRealEstate()->where('price', '>=', 100)->take(2)->get();

        // 1. Full oversell refund (single order cancelled & refunded, Payment status = 'refunded')
        [$fullOrder, $fullPay] = $this->createPendingOrderAndPayment($consumer, $products[0], 1, 'order_full_oversell_ui');
        $fullPay->update(['razorpay_payment_id' => 'pay_full_oversell_ui', 'status' => 'refunded']);
        $fullOrder->update([
            'order_status' => 'cancelled',
            'payment_status' => 'refunded',
            'gateway_payment_id' => 'pay_full_oversell_ui',
        ]);

        $this->actingAs($consumer)->get(route('payment.success', ['payment_id' => $fullPay->id]))
            ->assertOk()
            ->assertSee('Automatic Refund Issued')
            ->assertSee('Refunded')
            ->assertDontSee('Thank you for your order!');

        // 2. Partial cart refund (item A confirmed & paid, item B cancelled & refund_initiated)
        $ordPaid = Order::create([
            'order_number' => 'ORD-UI-PAID',
            'product_id' => $products[0]->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'UI Buyer',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'shipping_address' => 'Test Addr',
            'city' => 'Noida',
            'quantity' => 1,
            'unit_price' => 150,
            'total_amount' => 150,
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'order_status' => 'pending',
            'gateway_payment_id' => 'pay_part_oversell_ui',
        ]);
        $ordRefunded = Order::create([
            'order_number' => 'ORD-UI-REFUND',
            'product_id' => $products[1]->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'UI Buyer',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'shipping_address' => 'Test Addr',
            'city' => 'Noida',
            'quantity' => 1,
            'unit_price' => 250,
            'total_amount' => 250,
            'payment_method' => 'razorpay',
            'payment_status' => 'refund_initiated',
            'order_status' => 'cancelled',
            'gateway_payment_id' => 'pay_part_oversell_ui',
        ]);
        $partPay = Payment::create([
            'user_id' => $consumer->id,
            'order_id' => $ordPaid->id,
            'razorpay_order_id' => 'order_part_oversell_ui',
            'razorpay_payment_id' => 'pay_part_oversell_ui',
            'payment_method' => 'upi',
            'amount' => 400,
            'status' => 'success',
        ]);

        $this->actingAs($consumer)->get(route('payment.success', ['payment_id' => $partPay->id]))
            ->assertOk()
            ->assertSee('Partial Refund Initiated')
            ->assertSee('Partially Refunded');
    }

    public function test_payment_authorized_webhook_validates_entity_and_rejects_mismatches_and_duplicates(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();

        [$otherOrd, $otherPay] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_auth_other_1');
        $otherPay->update(['razorpay_payment_id' => 'pay_auth_taken_1', 'status' => 'success']);

        [$order, $payment, $paise] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_auth_val_1');

        $postAuth = function (array $payloadArr, string $eventId) {
            $body = json_encode($payloadArr);
            return $this->call('POST', route('razorpay.webhook'), [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'whsec_test_789'),
                'HTTP_X_RAZORPAY_EVENT_ID' => $eventId,
            ], $body);
        };

        // 1. Amount mismatch -> 422 amount_mismatch (not stored)
        $postAuth([
            'event' => 'payment.authorized',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_auth_bad_amt',
                'order_id' => 'order_auth_val_1',
                'amount' => $paise - 100,
                'currency' => 'INR',
                'status' => 'authorized',
            ]]],
        ], 'evt_auth_bad_amt')->assertStatus(422)->assertJson(['status' => 'amount_mismatch']);
        $this->assertNull($payment->fresh()->razorpay_payment_id);

        // 2. Wrong entity status -> 422 payment_not_authorized
        $postAuth([
            'event' => 'payment.authorized',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_auth_bad_st',
                'order_id' => 'order_auth_val_1',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'failed',
            ]]],
        ], 'evt_auth_bad_st')->assertStatus(422)->assertJson(['status' => 'payment_not_authorized']);

        // 3. Duplicate payment_id already assigned to another Payment -> 422 duplicate_payment_id (no 503 QueryException!)
        $postAuth([
            'event' => 'payment.authorized',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_auth_taken_1',
                'order_id' => 'order_auth_val_1',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'authorized',
            ]]],
        ], 'evt_auth_dup_pid')->assertStatus(422)->assertJson(['status' => 'duplicate_payment_id']);
        $this->assertNull($payment->fresh()->razorpay_payment_id);

        // 4. Valid payment.authorized records pay_id cleanly while keeping status 'pending'
        $postAuth([
            'event' => 'payment.authorized',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_auth_valid_1',
                'order_id' => 'order_auth_val_1',
                'amount' => $paise,
                'currency' => 'INR',
                'status' => 'authorized',
                'method' => 'card',
            ]]],
        ], 'evt_auth_valid_1')->assertOk()->assertJson(['status' => 'ok']);
        $this->assertEquals('pending', $payment->fresh()->status);
        $this->assertEquals('pay_auth_valid_1', $payment->fresh()->razorpay_payment_id);
        $this->assertEquals('card', $payment->fresh()->payment_method);
    }

    public function test_reconcile_minor_consistencies_cancelled_expired_failed_orders_and_abandoned_unlocks(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();

        // 1. Expired (>10m) all-failed payment also cancels pending order cleanly (matches empty_attempts expiry)
        [$failOrd, $failPay, $failPaise] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rec_exp_fail_1');
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $failOrd->id)->update(['created_at' => now()->subMinutes(15)]);
        \Illuminate\Support\Facades\DB::table('payments')->where('id', $failPay->id)->update(['created_at' => now()->subMinutes(15)]);

        // 2. Old (>2h) abandoned InfoUnlock with zero payment attempts is cleaned up to 'failed'
        $unlockAbandoned = InfoUnlock::create([
            'transaction_ref' => 'INF-ABANDON-1',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Abandoned Unlock',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'amount' => 100,
            'currency' => 'INR',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_unlock_abandon_1',
            'payment_status' => 'pending',
        ]);
        \Illuminate\Support\Facades\DB::table('info_unlocks')->where('id', $unlockAbandoned->id)->update([
            'created_at' => now()->subHours(3),
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/orders/order_rec_exp_fail_1/payments*' => Http::response([
                'count' => 1,
                'items' => [[
                    'id' => 'pay_rec_exp_fail_1',
                    'order_id' => 'order_rec_exp_fail_1',
                    'amount' => $failPaise,
                    'currency' => 'INR',
                    'status' => 'failed',
                ]],
            ], 200),
            'https://api.razorpay.com/v1/orders/order_unlock_abandon_1/payments*' => Http::response([
                'items' => [],
            ], 200),
        ]);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertEquals('failed', $failPay->fresh()->status);
        $this->assertEquals('failed', $failOrd->fresh()->payment_status);
        $this->assertEquals('cancelled', $failOrd->fresh()->order_status);
        $this->assertEquals('failed', $unlockAbandoned->fresh()->payment_status);
    }

    public function test_seller_order_status_route_enforces_payment_terminal_and_cancellation_rules(): void
    {
        Mail::fake();
        $admin = User::where('email', 'admin@infobazaar.test')->firstOrFail();
        $seller = User::where('email', 'seller@infobazaar.test')->firstOrFail();
        $otherSeller = User::create([
            'name' => 'Other Seller',
            'email' => 'other.seller@example.com',
            'phone' => '9876548888',
            'password' => bcrypt('Secret@123'),
            'role' => 'seller',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::where('user_id', $seller->id)->approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();
        $product->update(['stock_quantity' => 10, 'is_available' => true, 'availability_status' => 'available']);

        // 1. Unpaid order: seller AND admin cannot advance status via seller.orders.status, nor override payment_status
        [$unpaidOrder, $unpaidPay] = $this->createPendingOrderAndPayment($consumer, $product, 2, 'order_seller_unpaid');

        $this->actingAs($seller)->postJson(route('seller.orders.status', $unpaidOrder->order_number), [
            'order_status' => 'confirmed',
        ])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('seller.orders.status', $unpaidOrder->order_number), [
            'order_status' => 'delivered',
        ])->assertStatus(422);
        $this->actingAs($seller)->postJson(route('seller.orders.status', $unpaidOrder->order_number), [
            'order_status' => 'pending',
            'payment_status' => 'paid',
        ])->assertStatus(422);
        $this->assertEquals('pending', $unpaidOrder->fresh()->order_status);
        $this->assertEquals('pending', $unpaidOrder->fresh()->payment_status);

        // Unauthorized seller blocked with 403
        $this->actingAs($otherSeller)->postJson(route('seller.orders.status', $unpaidOrder->order_number), [
            'order_status' => 'cancelled',
        ])->assertStatus(403);

        // 2. Legacy COD unpaid row cannot auto-mark itself paid via seller.orders.status
        $legacyCodOrder = Order::create([
            'order_number' => 'ORD-LEGACY-COD-1',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Legacy',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'shipping_address' => 'Test Addr',
            'city' => 'Noida',
            'quantity' => 1,
            'unit_price' => 100,
            'total_amount' => 100,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'order_status' => 'pending',
        ]);
        $this->actingAs($seller)->postJson(route('seller.orders.status', $legacyCodOrder->order_number), [
            'order_status' => 'delivered',
        ])->assertStatus(422);
        $this->assertEquals('pending', $legacyCodOrder->fresh()->payment_status);
        $this->assertEquals('pending', $legacyCodOrder->fresh()->order_status);

        // 3. Paid order: seller can confirm -> deliver, then cannot revert delivered
        [$paidOrder, $paidPay] = $this->createPendingOrderAndPayment($consumer, $product, 2, 'order_seller_paid_1');
        $paidPay->update(['razorpay_payment_id' => 'pay_seller_paid_1', 'status' => 'success']);
        $paidOrder->update(['payment_status' => 'paid', 'gateway_payment_id' => 'pay_seller_paid_1']);
        $product->decrement('stock_quantity', 2);

        $this->actingAs($seller)->post(route('seller.orders.status', $paidOrder->order_number), [
            'order_status' => 'delivered',
        ])->assertRedirect();
        $this->assertEquals('delivered', $paidOrder->fresh()->order_status);

        $this->actingAs($seller)->postJson(route('seller.orders.status', $paidOrder->order_number), [
            'order_status' => 'pending',
        ])->assertStatus(422);
        $this->assertEquals('delivered', $paidOrder->fresh()->order_status);

        // 4. Seller cancelling a paid non-delivered order restores stock and initiates refund atomically
        [$cancelOrd, $cancelPay, $cancelPaise] = $this->createPendingOrderAndPayment($consumer, $product, 2, 'order_seller_cancel_1');
        $cancelPay->update(['razorpay_payment_id' => 'pay_seller_cancel_1', 'status' => 'success']);
        $cancelOrd->update(['payment_status' => 'paid', 'gateway_payment_id' => 'pay_seller_cancel_1']);
        $product->decrement('stock_quantity', 2); // stock now 6

        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_seller_cancel_1/refund' => Http::response([
                'id' => 'rfnd_seller_cancel_1',
                'payment_id' => 'pay_seller_cancel_1',
                'amount' => $cancelPaise,
                'status' => 'processed',
            ], 200),
        ]);

        $this->actingAs($seller)->post(route('seller.orders.status', $cancelOrd->order_number), [
            'order_status' => 'cancelled',
        ])->assertRedirect();

        $this->assertEquals('cancelled', $cancelOrd->fresh()->order_status);
        $this->assertEquals('refunded', $cancelOrd->fresh()->payment_status);
        $this->assertEquals(8, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $cancelOrd->id,
            'razorpay_refund_id' => 'rfnd_seller_cancel_1',
            'status' => 'processed',
        ]);

        // Cancelled order cannot be reopened by seller
        $this->actingAs($seller)->postJson(route('seller.orders.status', $cancelOrd->order_number), [
            'order_status' => 'confirmed',
        ])->assertStatus(422);
    }

    public function test_migration_preflight_blocks_duplicates_and_empty_strings_and_supports_partial_resume_and_rollback(): void
    {
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->firstOrFail();

        $migrationPayments = require database_path('migrations/2026_12_14_000001_harden_payments_webhooks_and_refunds.php');
        $migrationClaimLock = require database_path('migrations/2026_12_14_000002_add_refund_claim_lock_to_payment_refunds_table.php');
        $migrationUnlocks = require database_path('migrations/2026_12_15_000001_add_unique_gateway_indexes_to_info_unlocks_table.php');

        // Roll back indexes cleanly via down() to test preflight + partial resumption
        $migrationClaimLock->down();
        $migrationPayments->down();
        $migrationUnlocks->down();

        // Insert duplicates + empty strings across all 4 covered columns
        $order = Order::create([
            'order_number' => 'ORD-PREFLIGHT-1',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Preflight Buyer',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'shipping_address' => 'Addr',
            'city' => 'Noida',
            'quantity' => 1,
            'unit_price' => 100,
            'total_amount' => 100,
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'pending',
        ]);

        $pId1 = \Illuminate\Support\Facades\DB::table('payments')->insertGetId([
            'user_id' => $consumer->id,
            'order_id' => $order->id,
            'razorpay_order_id' => 'order_dup_mig_1',
            'razorpay_payment_id' => '',
            'amount' => 100,
            'status' => 'pending',
        ]);
        $pId2 = \Illuminate\Support\Facades\DB::table('payments')->insertGetId([
            'user_id' => $consumer->id,
            'order_id' => $order->id,
            'razorpay_order_id' => 'order_dup_mig_1',
            'razorpay_payment_id' => 'pay_dup_mig_1',
            'amount' => 100,
            'status' => 'pending',
        ]);
        $pId3 = \Illuminate\Support\Facades\DB::table('payments')->insertGetId([
            'user_id' => $consumer->id,
            'order_id' => $order->id,
            'razorpay_order_id' => 'order_unique_mig_3',
            'razorpay_payment_id' => 'pay_dup_mig_1',
            'amount' => 100,
            'status' => 'pending',
        ]);

        $uId1 = \Illuminate\Support\Facades\DB::table('info_unlocks')->insertGetId([
            'transaction_ref' => 'INF-MIG-1',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'U1',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'amount' => 100,
            'currency' => 'INR',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_ul_dup_1',
            'gateway_payment_id' => '',
            'payment_status' => 'pending',
        ]);
        $uId2 = \Illuminate\Support\Facades\DB::table('info_unlocks')->insertGetId([
            'transaction_ref' => 'INF-MIG-2',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'U2',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'amount' => 100,
            'currency' => 'INR',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_ul_dup_1',
            'gateway_payment_id' => 'pay_ul_dup_1',
            'payment_status' => 'pending',
        ]);
        $uId3 = \Illuminate\Support\Facades\DB::table('info_unlocks')->insertGetId([
            'transaction_ref' => 'INF-MIG-3',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'U3',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'amount' => 100,
            'currency' => 'INR',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_ul_unique_3',
            'gateway_payment_id' => 'pay_ul_dup_1',
            'payment_status' => 'pending',
        ]);

        // 1. Payments migration aborts safely reporting duplicate values & row IDs WITHOUT deleting rows
        try {
            $migrationPayments->up();
            $this->fail('Expected RuntimeException for duplicate payment gateway values.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('payments.razorpay_order_id', $e->getMessage());
            $this->assertStringContainsString('order_dup_mig_1', $e->getMessage());
            $this->assertStringContainsString((string) $pId1, $e->getMessage());
            $this->assertStringContainsString((string) $pId2, $e->getMessage());
            $this->assertStringContainsString('payments.razorpay_payment_id', $e->getMessage());
            $this->assertStringContainsString('pay_dup_mig_1', $e->getMessage());
            $this->assertStringContainsString((string) $pId3, $e->getMessage());
        }
        $this->assertEquals(3, \Illuminate\Support\Facades\DB::table('payments')->count());

        // 2. InfoUnlocks migration aborts safely reporting duplicate values & empty strings WITHOUT deleting rows
        try {
            $migrationUnlocks->up();
            $this->fail('Expected RuntimeException for duplicate info_unlocks gateway values.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('info_unlocks.gateway_order_id', $e->getMessage());
            $this->assertStringContainsString('order_ul_dup_1', $e->getMessage());
            $this->assertStringContainsString((string) $uId1, $e->getMessage());
            $this->assertStringContainsString((string) $uId2, $e->getMessage());
            $this->assertStringContainsString('info_unlocks.gateway_payment_id', $e->getMessage());
            $this->assertStringContainsString('pay_ul_dup_1', $e->getMessage());
            $this->assertStringContainsString((string) $uId3, $e->getMessage());
        }
        $this->assertEquals(3, \Illuminate\Support\Facades\DB::table('info_unlocks')->count());

        // 3. Simulate manual remediation + partial execution recovery (up() succeeds even when re-run)
        \Illuminate\Support\Facades\DB::table('payments')->where('id', $pId1)->update(['razorpay_payment_id' => null]);
        \Illuminate\Support\Facades\DB::table('payments')->where('id', $pId2)->update(['razorpay_order_id' => 'order_rem_2', 'razorpay_payment_id' => null]);
        \Illuminate\Support\Facades\DB::table('info_unlocks')->where('id', $uId1)->update(['gateway_payment_id' => null]);
        \Illuminate\Support\Facades\DB::table('info_unlocks')->where('id', $uId2)->update(['gateway_order_id' => 'order_ul_rem_2', 'gateway_payment_id' => null]);

        $migrationPayments->up();
        $migrationPayments->up(); // Safe when re-run after partial completion
        $migrationClaimLock->up();
        $migrationUnlocks->up();
        $migrationUnlocks->up();

        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasIndex('payments', 'payments_razorpay_order_id_unique'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasIndex('info_unlocks', 'info_unlocks_gateway_payment_id_unique'));
    }

    public function test_refund_lookup_paginates_skips_incomplete_and_reconcile_counts_and_unlock_currency_and_logs(): void
    {
        Log::spy();
        $consumer = User::where('email', 'consumer@infobazaar.test')->firstOrFail();
        $product = Product::approved()->nonRealEstate()->where('price', '>=', 100)->firstOrFail();

        // A. Paginated GET /payments/{id}/refunds adopts refund on page 2 without calling POST /refund
        [$ordPag, $payPag, $paisePag] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_pg_1');
        $payPag->update(['razorpay_payment_id' => 'pay_rfnd_pg_1', 'status' => 'success']);
        $ordPag->update(['payment_status' => 'refund_initiated', 'order_status' => 'cancelled', 'gateway_payment_id' => 'pay_rfnd_pg_1']);
        PaymentRefund::create([
            'payment_id' => $payPag->id,
            'order_id' => $ordPag->id,
            'active_lock_key' => "order:{$ordPag->id}",
            'razorpay_refund_id' => null,
            'razorpay_payment_id' => 'pay_rfnd_pg_1',
            'amount' => (float) $ordPag->total_amount,
            'status' => 'failed_transient',
        ]);
        $refundPage1 = [];
        for ($i = 1; $i <= 100; $i++) {
            $refundPage1[] = ['id' => "rfnd_other_{$i}", 'amount' => 100, 'status' => 'processed', 'notes' => ['order_number' => "OTHER-{$i}"]];
        }
        $refundPage2 = [[
            'id' => 'rfnd_page2_found',
            'amount' => $paisePag,
            'status' => 'processed',
            'notes' => ['order_number' => $ordPag->order_number],
        ]];

        // B. Truncated GET /payments/{id}/refunds skips POST /refund blindly (stays failed_transient)
        [$ordInc, $payInc] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_inc_1');
        $payInc->update(['razorpay_payment_id' => 'pay_rfnd_inc_1', 'status' => 'success']);
        $ordInc->update(['payment_status' => 'refund_initiated', 'order_status' => 'cancelled', 'gateway_payment_id' => 'pay_rfnd_inc_1']);
        $incRow = PaymentRefund::create([
            'payment_id' => $payInc->id,
            'order_id' => $ordInc->id,
            'active_lock_key' => "order:{$ordInc->id}",
            'razorpay_refund_id' => null,
            'razorpay_payment_id' => 'pay_rfnd_inc_1',
            'amount' => (float) $ordInc->total_amount,
            'status' => 'failed_transient',
        ]);

        // C. Section 3 orphaned refund order hitting 503 stays failed_transient -> NOT counted in refundSettled
        [$ord503, $pay503] = $this->createPendingOrderAndPayment($consumer, $product, 1, 'order_rfnd_503_1');
        $pay503->update(['razorpay_payment_id' => 'pay_rfnd_503_1', 'status' => 'success']);
        $ord503->update(['payment_status' => 'refund_initiated', 'order_status' => 'cancelled', 'gateway_payment_id' => 'pay_rfnd_503_1']);
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $ord503->id)->update(['updated_at' => now()->subMinutes(5)]);

        // D. Ambiguous InfoUnlock capture logs Log::critical; E. Stored USD InfoUnlock rejects INR payment
        $unlockAmbig = InfoUnlock::create([
            'transaction_ref' => 'INF-AMBIG-LOG',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'Ambig U',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'amount' => 100,
            'currency' => 'INR',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_ul_ambig_1',
            'payment_status' => 'pending',
        ]);
        \Illuminate\Support\Facades\DB::table('info_unlocks')->where('id', $unlockAmbig->id)->update(['created_at' => now()->subMinutes(10)]);

        $unlockUsd = InfoUnlock::create([
            'transaction_ref' => 'INF-USD-1',
            'product_id' => $product->id,
            'user_id' => $consumer->id,
            'buyer_name' => 'USD U',
            'buyer_phone' => '9876543210',
            'buyer_email' => 'consumer@infobazaar.test',
            'amount' => 50,
            'currency' => 'USD',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_ul_usd_1',
            'payment_status' => 'pending',
        ]);
        \Illuminate\Support\Facades\DB::table('info_unlocks')->where('id', $unlockUsd->id)->update(['created_at' => now()->subMinutes(10)]);

        $incPostFired = false;
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_rfnd_pg_1/refunds*' => Http::sequence()
                ->push(['count' => 100, 'items' => $refundPage1], 200)
                ->push(['count' => 1, 'items' => $refundPage2], 200),
            'https://api.razorpay.com/v1/payments/pay_rfnd_inc_1/refunds*' => Http::response([
                'count' => 25,
                'items' => [['id' => 'rfnd_partial', 'amount' => 100, 'status' => 'processed']],
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_rfnd_inc_1/refund' => function () use (&$incPostFired) {
                $incPostFired = true;
                return Http::response(['id' => 'rfnd_dup_bad', 'status' => 'processed'], 200);
            },
            'https://api.razorpay.com/v1/payments/pay_rfnd_503_1/refund' => Http::response(['error' => 'unavailable'], 503),
            'https://api.razorpay.com/v1/orders/order_ul_ambig_1/payments*' => Http::response([
                'count' => 2,
                'items' => [
                    ['id' => 'pay_u_a1', 'order_id' => 'order_ul_ambig_1', 'amount' => 10000, 'currency' => 'INR', 'status' => 'captured'],
                    ['id' => 'pay_u_a2', 'order_id' => 'order_ul_ambig_1', 'amount' => 10000, 'currency' => 'INR', 'status' => 'captured'],
                ],
            ], 200),
            'https://api.razorpay.com/v1/orders/order_ul_usd_1/payments*' => Http::response([
                'count' => 1,
                'items' => [
                    ['id' => 'pay_usd_wrong_cur', 'order_id' => 'order_ul_usd_1', 'amount' => 5000, 'currency' => 'INR', 'status' => 'captured'],
                ],
            ], 200),
        ]);

        // Run incomplete retry directly -> must NOT fire POST /refund
        \App\Http\Controllers\BuyController::processRefundForOrder($ordInc, 'Incomplete lookup retry');
        $this->assertFalse($incPostFired);
        $this->assertEquals('failed_transient', $incRow->fresh()->status);

        // Run reconcile across A, B, C, D, E
        $this->artisan('payments:reconcile')
            ->expectsOutput('Reconciled 0 pending Razorpay payment(s), 1 refund(s), and 0 info unlock(s).')
            ->assertSuccessful();

        $this->assertEquals('refunded', $ordPag->fresh()->payment_status);
        $this->assertDatabaseHas('payment_refunds', [
            'order_id' => $ordPag->id,
            'razorpay_refund_id' => 'rfnd_page2_found',
            'status' => 'processed',
        ]);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'pay_rfnd_pg_1/refunds') && str_contains($req->url(), 'skip=100'));

        $this->assertEquals('pending', $unlockAmbig->fresh()->payment_status);
        $this->assertEquals('pending', $unlockUsd->fresh()->payment_status);

        Log::shouldHaveReceived('critical')->withArgs(fn ($msg, $ctx = []) =>
            str_contains($msg, 'Razorpay InfoUnlock reconciliation found multiple captured payments for order')
            && ($ctx['unlock_id'] ?? null) === $unlockAmbig->id
        );

        // Webhook with INR for USD InfoUnlock is rejected cleanly with currency_mismatch
        $usdBody = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_usd_wrong_cur',
                'order_id' => 'order_ul_usd_1',
                'amount' => 5000,
                'currency' => 'INR',
                'status' => 'captured',
            ]]],
        ]);
        $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $usdBody, 'whsec_test_789'),
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_usd_inr_reject',
        ], $usdBody)->assertStatus(422)->assertJson(['status' => 'currency_mismatch']);
        $this->assertEquals('pending', $unlockUsd->fresh()->payment_status);
    }
}
