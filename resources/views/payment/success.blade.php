
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Successful</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center p-4">

<div class="bg-white max-w-md w-full rounded-2xl shadow-xl p-8 text-center">

    <div class="w-20 h-20 bg-green-100 text-green-600 rounded-full flex items-center justify-center mx-auto mb-5 text-5xl">
        ✓
    </div>

    <h1 class="text-3xl font-bold text-gray-800 mb-2">
        Payment Successful!
    </h1>

    <p class="text-gray-500 mb-6">
        Your payment has been completed successfully.
    </p>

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
                <span class="text-green-600 font-semibold">Paid</span>
            </div>
        </div>

        @if(isset($orders) && $orders->count() > 1)
            <div class="border-t mt-4 pt-3 text-left space-y-2">
                <p class="text-xs font-bold uppercase text-gray-500">Items Purchased ({{ $orders->count() }})</p>
                @foreach($orders as $ord)
                    <div class="flex justify-between text-xs text-gray-700">
                        <span class="truncate pr-2">{{ $ord->product?->title }} (&times;{{ $ord->quantity }})</span>
                        <span class="font-semibold shrink-0">&#8377;{{ number_format((float) $ord->total_amount, 2) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <p class="text-gray-500 text-sm mb-6">
        Thank you for your order!
    </p>

    <a href="{{ url('/') }}"
       class="block bg-green-600 hover:bg-green-700 text-white font-semibold py-3 rounded-xl transition">
        Continue Shopping
    </a>

</div>

</body>
</html>
