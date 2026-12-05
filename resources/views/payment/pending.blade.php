
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Pending</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center p-4">

<div class="bg-white max-w-md w-full rounded-2xl shadow-xl p-8 text-center">

    <div class="w-20 h-20 bg-yellow-100 text-yellow-600 rounded-full flex items-center justify-center mx-auto mb-5 text-5xl">
        !
    </div>

    <h1 class="text-3xl font-bold text-gray-800 mb-2">
        Payment Pending
    </h1>

    <p class="text-gray-500 mb-6">
        Your payment is being processed. Please wait for confirmation.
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
            <span class="text-yellow-600 font-semibold">Pending</span>
        </div>

    </div>

    <p class="text-sm text-gray-500 mb-6">
        Please check your order status again later.
    </p>

    <a href="{{ url('/') }}"
       class="block bg-yellow-500 hover:bg-yellow-600 text-white font-semibold py-3 rounded-xl transition">
        Back to Home
    </a>

</div>

</body>
</html>
