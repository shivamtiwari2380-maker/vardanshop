<?php

namespace App\Http\Controllers;

use App\Models\InfoUnlock;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Support\UnlockTokenManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MoreInfoController extends Controller
{
    public function start(Request $request, Product $product): View|RedirectResponse
    {
        if ($product->status !== 'approved') {
            abort(404);
        }

        $user = $request->user();
        $guestToken = UnlockTokenManager::currentToken($request);

        if ($product->isUnlockedFor($user, $guestToken)) {
            return redirect()
                ->to(route('products.show', $product) . '#unlocked-info')
                ->with('success', 'You have already unlocked full information for this listing.');
        }

        $product->load(['category', 'subcategory']);
        $unlockPrice = $product->effectiveUnlockPrice();

        $seo = [
            'title' => "Unlock More Information - {$product->title} | InfoBazaar",
            'description' => "Submit your requirement and pay ₹" . number_format($unlockPrice, 0) . " to unlock verified seller contact and full product details.",
            'robots' => 'noindex,follow',
        ];

        return view('more-info.start', compact('product', 'unlockPrice', 'user', 'seo'));
    }

    public function initiatePayment(Request $request, Product $product): RedirectResponse
    {
        if ($product->status !== 'approved') {
            abort(404);
        }

        $user = $request->user();
        $guestToken = UnlockTokenManager::getOrCreateToken($request);

        if ($product->isUnlockedFor($user, $guestToken)) {
            return redirect()
                ->to(route('products.show', $product) . '#unlocked-info')
                ->with('success', 'Information is already unlocked for your account.');
        }

        $validated = $request->validate([
            'buyer_name' => ['required', 'string', 'max:150'],
            'buyer_phone' => ['required', 'string', 'min:8', 'max:25'],
            'buyer_email' => ['required', 'email', 'max:150'],
            'buyer_city' => ['nullable', 'string', 'max:100'],
            'buyer_requirement' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        // Always compute unlock price strictly on the server
        $amount = $product->effectiveUnlockPrice();
        $paymentMode = SiteSetting::getValue('payment_mode', 'demo');
        $razorpayKey = (string) config('services.razorpay.key', '');
        $razorpaySecret = (string) config('services.razorpay.secret', '');

        $gateway = ($paymentMode === 'razorpay' && $razorpayKey && $razorpaySecret) ? 'razorpay' : 'demo';
        $gatewayOrderId = null;

        if ($gateway === 'razorpay') {
            try {
                $response = Http::withBasicAuth($razorpayKey, $razorpaySecret)
                    ->timeout(15)
                    ->post('https://api.razorpay.com/v1/orders', [
                        'amount' => (int) round($amount * 100),
                        'currency' => 'INR',
                        'receipt' => 'INF-' . strtoupper(Str::random(8)),
                        'notes' => [
                            'product_id' => (string) $product->id,
                            'buyer_email' => $validated['buyer_email'],
                        ],
                    ]);
            } catch (\Throwable $e) {
                Log::warning('Razorpay InfoUnlock order creation API unreachable', [
                    'product_id' => $product->id,
                    'error' => get_class($e),
                ]);
                return back()->withInput()->with('error', 'Unable to reach Razorpay gateway right now. Please try again.');
            }

            if ($response->successful() && $response->json('id')) {
                $gatewayOrderId = (string) $response->json('id');
            } else {
                Log::error('Razorpay InfoUnlock order creation failed', [
                    'product_id' => $product->id,
                    'status' => $response->status(),
                ]);
                return back()->withInput()->with('error', 'Unable to initialize Razorpay gateway right now. Please try again.');
            }
        }

        try {
            $unlock = InfoUnlock::create([
                'transaction_ref' => 'INF-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6)),
                'product_id' => $product->id,
                'user_id' => $user?->id,
                'guest_token_hash' => UnlockTokenManager::hashToken($guestToken),
                'buyer_name' => $validated['buyer_name'],
                'buyer_phone' => $validated['buyer_phone'],
                'buyer_email' => $validated['buyer_email'],
                'buyer_city' => $validated['buyer_city'] ?? null,
                'buyer_requirement' => $validated['buyer_requirement'],
                'amount' => $amount,
                'currency' => 'INR',
                'gateway' => $gateway,
                'gateway_order_id' => $gatewayOrderId,
                'payment_status' => 'pending',
            ]);
        } catch (\Throwable $e) {
            if ($gatewayOrderId) {
                Log::error('Orphan Razorpay InfoUnlock order failed locally', [
                    'gateway_order_id' => $gatewayOrderId,
                    'product_id' => $product->id,
                    'error' => get_class($e),
                ]);
            }
            return back()->withInput()->with('error', 'Unable to create unlock session. Please retry.');
        }

        return redirect()->route('payments.checkout', $unlock->transaction_ref);
    }

    public function checkout(Request $request, InfoUnlock $unlock): View|RedirectResponse
    {
        $this->authorizeUnlockAccess($request, $unlock);

        $unlock->load(['product.category', 'product.subcategory']);

        if ($unlock->isPaid()) {
            return redirect()
                ->to(route('products.show', $unlock->product) . '#unlocked-info')
                ->with('success', 'Payment already verified. Full information is unlocked below.');
        }

        $razorpayKey = (string) config('services.razorpay.key', '');

        $seo = [
            'title' => "Payment Gateway - {$unlock->transaction_ref} | InfoBazaar",
            'description' => 'Secure payment checkout to unlock verified seller & product information.',
            'robots' => 'noindex,nofollow',
        ];

        return view('more-info.checkout', compact('unlock', 'razorpayKey', 'seo'));
    }

    public function verifyPayment(Request $request, InfoUnlock $unlock): RedirectResponse
    {
        $this->authorizeUnlockAccess($request, $unlock);

        if ($unlock->isPaid()) {
            return redirect()
                ->to(route('products.show', $unlock->product) . '#unlocked-info')
                ->with('success', 'Information unlocked!');
        }

        if ($unlock->gateway === 'razorpay') {
            $data = $request->validate([
                'razorpay_payment_id' => ['required', 'string', 'max:120', 'regex:/^pay_[A-Za-z0-9_]+$/'],
                'razorpay_order_id' => ['required', 'string', 'max:120', 'regex:/^order_[A-Za-z0-9_]+$/'],
                'razorpay_signature' => ['required', 'string', 'max:255'],
            ]);

            if (!hash_equals((string) $unlock->gateway_order_id, $data['razorpay_order_id'])) {
                abort(403, 'Order mismatch detected.');
            }

            if (InfoUnlock::where('gateway_payment_id', $data['razorpay_payment_id'])->where('id', '!=', $unlock->id)->exists()) {
                abort(403, 'Duplicate Razorpay payment reference detected.');
            }

            $razorpayKey = (string) config('services.razorpay.key', '');
            $secret = (string) config('services.razorpay.secret', '');
            if ($razorpayKey === '' || $secret === '') {
                abort(500, 'Razorpay credentials are not configured.');
            }
            $expectedSignature = hash_hmac('sha256', $data['razorpay_order_id'] . '|' . $data['razorpay_payment_id'], $secret);

            if (!hash_equals($expectedSignature, $data['razorpay_signature'])) {
                Log::warning('Razorpay InfoUnlock verify signature mismatch', ['unlock_id' => $unlock->id]);
                return back()->with('error', 'Payment signature verification failed. Please try again.');
            }

            $expectedPaise = (int) round(((float) $unlock->amount) * 100);
            $expectedCurrency = strtoupper((string) ($unlock->currency ?: 'INR'));
            $unlockStatus = 'pending';
            $verifiedMethod = 'razorpay';

            $verification = PaymentController::verifyRazorpayPaymentViaApi(
                $data['razorpay_payment_id'],
                (string) $unlock->gateway_order_id,
                $expectedPaise,
                $expectedCurrency
            );

            if ($verification['outcome'] === 'captured') {
                $verifiedMethod = $verification['method'] ?: $verifiedMethod;
                $unlockStatus = 'paid';
            } elseif ($verification['outcome'] === 'failed') {
                $verifiedMethod = $verification['method'] ?: $verifiedMethod;
                $unlockStatus = 'failed';
            } elseif ($verification['outcome'] === 'rejected') {
                if (in_array($verification['reason'] ?? '', ['amount_mismatch', 'currency_mismatch', 'api_rejected'], true)) {
                    DB::transaction(function () use ($unlock, $data) {
                        $locked = InfoUnlock::whereKey($unlock->id)->lockForUpdate()->firstOrFail();
                        if (!$locked->isPaid()) {
                            $locked->update(['payment_status' => 'failed']);
                        }
                    });
                }
                abort(403, $verification['message'] ?? 'Payment could not be verified with Razorpay.');
            }

            DB::transaction(function () use ($unlock, $data, $unlockStatus, $verifiedMethod) {
                $locked = InfoUnlock::whereKey($unlock->id)->lockForUpdate()->firstOrFail();
                if ($locked->isPaid()) {
                    return;
                }

                if (InfoUnlock::where('gateway_payment_id', $data['razorpay_payment_id'])->where('id', '!=', $locked->id)->exists()) {
                    abort(403, 'Duplicate Razorpay payment reference detected.');
                }

                if ($locked->payment_status === 'failed' && $unlockStatus !== 'paid') {
                    return;
                }

                $locked->update([
                    'gateway_payment_id' => $data['razorpay_payment_id'],
                    'gateway_signature' => $data['razorpay_signature'],
                    'payment_method' => $verifiedMethod,
                    'payment_status' => $unlockStatus,
                    'paid_at' => $unlockStatus === 'paid' ? ($locked->paid_at ?? now()) : null,
                ]);
            });

            if ($unlockStatus !== 'paid') {
                return back()->with('error', 'Payment is still awaiting capture confirmation from Razorpay.');
            }
        } else {
            // Demo payment mode must only be permitted when configured on the server
            if (SiteSetting::getValue('payment_mode', 'demo') !== 'demo') {
                abort(403, 'Demo payments are disabled.');
            }

            $data = $request->validate([
                'payment_method' => ['required', 'in:upi,card,netbanking'],
                'upi_id' => ['nullable', 'string', 'max:100'],
            ]);

            DB::transaction(function () use ($unlock, $data) {
                $locked = InfoUnlock::whereKey($unlock->id)->lockForUpdate()->firstOrFail();
                if (!$locked->isPaid()) {
                    $locked->update([
                        'gateway_order_id' => $locked->gateway_order_id ?: ('DEMO-ORD-' . strtoupper(Str::random(8))),
                        'gateway_payment_id' => 'DEMO-PAY-' . strtoupper(Str::random(10)),
                        'payment_method' => $data['payment_method'],
                        'payment_status' => 'paid',
                        'paid_at' => now(),
                    ]);
                }
            });
        }

        return redirect()
            ->to(route('products.show', $unlock->product) . '#unlocked-info')
            ->with('unlocked_success', 'Payment successful! Verified seller contact details, exact address & full wholesale information are now unlocked.');
    }

    private function authorizeUnlockAccess(Request $request, InfoUnlock $unlock): void
    {
        $user = $request->user();
        $isAdmin = $user && $user->isAdmin();

        if ($isAdmin) {
            return;
        }

        // If unlock is tied to a registered user, strictly require that exact user
        if ($unlock->user_id !== null) {
            if ($user && $user->id === $unlock->user_id) {
                return;
            }
            abort(403, 'You are not authorized to access this payment session.');
        }

        // Otherwise validate guest HMAC token
        $guestToken = UnlockTokenManager::currentToken($request);
        $guestHash = UnlockTokenManager::hashToken($guestToken);

        if ($guestHash && $unlock->guest_token_hash && hash_equals($unlock->guest_token_hash, $guestHash)) {
            return;
        }

        abort(403, 'You are not authorized to access this payment session.');
    }
}
