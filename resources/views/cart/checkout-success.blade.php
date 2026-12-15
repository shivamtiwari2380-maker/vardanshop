@extends('layouts.app')

@section('content')
<div class="max-w-3xl mx-auto px-3 sm:px-6 lg:px-8 py-10">
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8 space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-4">
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-emerald-600">Orders Confirmed</span>
                <h1 class="text-2xl font-extrabold text-[#7A003C]">Thank You! All Cart Orders Placed</h1>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700">{{ $orders->count() }} Order(s)</span>
        </div>

        <div class="space-y-3">
            @foreach($orders as $ord)
                <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 flex flex-wrap items-center justify-between gap-3 text-sm">
                    <div class="min-w-0">
                        <span class="text-xs font-bold text-pink-600 block">{{ $ord->order_number }}</span>
                        <strong class="text-slate-900 block">{{ $ord->product?->title }}</strong>
                        <span class="text-xs text-slate-600">
                            Order Date: {{ $ord->created_at?->format('d M Y, h:i A') }} &bull;
                            Qty: {{ $ord->quantity }}
                            @if($ord->selected_size) &bull; Size: {{ strtoupper($ord->selected_size) }} @endif
                            @if($ord->selected_color) &bull; Color: {{ $ord->selected_color }} @endif
                        </span>
                    </div>
                    <div class="text-right">
                        <strong class="text-[#7A003C] block">&#8377;{{ number_format((float) $ord->total_amount, 2) }}</strong>
                        <a href="{{ route('orders.receipt', $ord->order_number) }}" class="text-xs font-bold text-pink-600 hover:underline">
                            {{ $ord->isDelivered() ? 'View Receipt' : 'Track Order (Receipt after Delivery)' }} &rarr;
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="p-4 rounded-xl bg-pink-50 border border-pink-200 flex items-center justify-between text-sm">
            <span class="font-bold text-[#7A003C]">Grand Total ({{ strtoupper($orders->first()->payment_method ?? 'RAZORPAY') }})</span>
            <strong class="text-lg text-[#7A003C]">&#8377;{{ number_format((float) $orders->sum('total_amount'), 2) }}</strong>
        </div>

        <div class="flex flex-wrap gap-3">
            <a href="{{ route('seller.dashboard', ['tab' => 'orders']) }}" class="px-5 py-2.5 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white text-xs font-bold transition">View My Orders</a>
            <a href="{{ route('home') }}" class="px-5 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-slate-800 text-xs font-bold transition">Continue Shopping</a>
        </div>
    </div>
</div>
@endsection
