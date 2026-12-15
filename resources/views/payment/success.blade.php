
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Successful</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center p-4">

@php
    $isFullRefund = $isFullRefund ?? false;
    $isPartialRefund = $isPartialRefund ?? false;
    $allRefundedCompleted = $isFullRefund && isset($orders) && $orders->every(fn ($o) => $o->payment_status === 'refunded');
    $hasRefundFailed = isset($orders) && $orders->contains(fn ($o) => $o->payment_status === 'refund_failed');
@endphp
<div class="bg-white max-w-md w-full rounded-2xl shadow-xl p-8 text-center">

    @if($isFullRefund)
        <div class="w-20 h-20 bg-amber-100 text-amber-600 rounded-full flex items-center justify-center mx-auto mb-5 text-5xl font-bold">
            !
        </div>

        <h1 class="text-2xl font-bold text-gray-800 mb-2">
            {{ $allRefundedCompleted ? 'Payment Captured — Automatic Refund Issued' : ($hasRefundFailed ? 'Order Cancelled — Refund Attention Needed' : 'Payment Captured — Automatic Refund Initiated') }}
        </h1>

        <p class="text-gray-600 text-sm mb-6">
            {{ $allRefundedCompleted
                ? 'Stock ran out or your reservation expired before capture, so your order was cancelled and a full refund has been issued.'
                : ($hasRefundFailed
                    ? 'Stock ran out or your reservation expired before capture, so your order was cancelled. Refund retry is pending — please contact support if not credited.'
                    : 'Stock ran out or your reservation expired before capture, so your order was cancelled and an automatic refund has been initiated.') }}
        </p>
    @elseif($isPartialRefund)
        <div class="w-20 h-20 bg-amber-100 text-amber-600 rounded-full flex items-center justify-center mx-auto mb-5 text-5xl font-bold">
            !
        </div>

        <h1 class="text-2xl font-bold text-gray-800 mb-2">
            Payment Completed — Partial Refund Initiated
        </h1>

        <p class="text-gray-600 text-sm mb-6">
            Available items in your cart were confirmed, while out-of-stock item(s) were automatically cancelled and queued for refund.
        </p>
    @else
        <div class="w-20 h-20 bg-green-100 text-green-600 rounded-full flex items-center justify-center mx-auto mb-5 text-5xl">
            ✓
        </div>

        <h1 class="text-3xl font-bold text-gray-800 mb-2">
            Payment Successful!
        </h1>

        <p class="text-gray-500 mb-6">
            Your payment has been completed successfully.
        </p>
    @endif

    <div class="bg-gray-50 rounded-xl p-5 mb-6">
        <p class="text-sm text-gray-500">Amount Paid</p>
        <h2 class="text-3xl font-bold text-gray-800 mt-2">
            ₹{{ number_format($payment->amount ?? 0, 2) }}
        </h2>

        <div class="border-t mt-5 pt-4 text-sm space-y-3 text-left">
            <div class="flex justify-between">
                <span class="text-gray-500">Order ID</span>
                <span class="font-medium">{{ $payment->razorpay_order_id ?? $payment->order_id ?? 'N/A' }}</span>
            </div>

            <div class="flex justify-between">
                <span class="text-gray-500">Payment ID</span>
                <span class="font-medium">{{ $payment->razorpay_payment_id ?? 'N/A' }}</span>
            </div>

            <div class="flex justify-between">
                <span class="text-gray-500">Method</span>
                <span class="font-medium uppercase">{{ $payment->payment_method ?? 'Razorpay' }}</span>
            </div>

            <div class="flex justify-between">
                <span class="text-gray-500">Status</span>
                @if($isFullRefund)
                    <span class="text-amber-700 font-semibold">
                        {{ $allRefundedCompleted ? 'Refunded' : ($hasRefundFailed ? 'Refund Pending Retry' : 'Refund Initiated') }}
                    </span>
                @elseif($isPartialRefund)
                    <span class="text-amber-700 font-semibold">Partially Refunded</span>
                @else
                    <span class="text-green-600 font-semibold">Paid</span>
                @endif
            </div>
        </div>

        @if(isset($orders) && ($orders->count() > 1 || $isFullRefund || $isPartialRefund))
            <div class="border-t mt-4 pt-3 text-left space-y-2">
                <p class="text-xs font-bold uppercase text-gray-500">Order Items ({{ $orders->count() }})</p>
                @foreach($orders as $ord)
                    <div class="flex justify-between items-center text-xs text-gray-700 gap-2">
                        <span class="truncate">{{ $ord->product?->title }} (&times;{{ $ord->quantity }})</span>
                        <span class="shrink-0 flex items-center gap-1.5">
                            <span class="font-semibold">&#8377;{{ number_format((float) $ord->total_amount, 2) }}</span>
                            @if($ord->order_status === 'cancelled' || in_array($ord->payment_status, ['refund_initiated', 'refunded', 'refund_failed'], true))
                                <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold uppercase text-[10px]">
                                    {{ str_replace('_', ' ', $ord->payment_status) }}
                                </span>
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <p class="text-gray-500 text-sm mb-6">
        {{ $isFullRefund ? 'Check My Orders for refund status updates.' : 'Thank you for your order!' }}
    </p>

    <a href="{{ url('/') }}"
       class="block bg-green-600 hover:bg-green-700 text-white font-semibold py-3 rounded-xl transition">
        Continue Shopping
    </a>

</div>

</body>
</html>
