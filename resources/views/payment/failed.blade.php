
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Failed</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center p-4">

<div class="bg-white max-w-md w-full rounded-2xl shadow-xl p-8 text-center">

    <div class="w-20 h-20 bg-red-100 text-red-600 rounded-full flex items-center justify-center mx-auto mb-5 text-5xl">
        ✕
    </div>

    <h1 class="text-3xl font-bold text-gray-800 mb-2">
        Payment Failed!
    </h1>

    <p class="text-gray-500 mb-6">
        Unfortunately, your payment could not be completed.
    </p>

    <div class="bg-gray-50 rounded-xl p-5 mb-6 text-left space-y-4">

        <div class="flex justify-between text-sm">
            <span class="text-gray-500">Order ID</span>
            <span class="font-semibold">{{ $payment->order_id ?? 'N/A' }}</span>
        </div>

        <div class="flex justify-between text-sm">
            <span class="text-gray-500">Amount</span>
            <span class="font-semibold">₹{{ number_format($payment->amount ?? 0, 2) }}</span>
        </div>

        <div class="flex justify-between text-sm">
            <span class="text-gray-500">Status</span>
            <span class="text-red-600 font-semibold">Failed</span>
        </div>

    </div>

    <p class="text-sm text-gray-500 mb-6">
        If money was debited, check the payment status before trying again.
    </p>

    @if($payment->order && $payment->order->product)
        <a href="{{ route('buy.show', $payment->order->product) }}"
           class="block bg-red-600 hover:bg-red-700 text-white font-semibold py-3 rounded-xl transition">
            Try Again
        </a>
    @else
        <a href="{{ url('/') }}"
           class="block bg-red-600 hover:bg-red-700 text-white font-semibold py-3 rounded-xl transition">
            Back to Home
        </a>
    @endif

</div>

</body>
</html>
