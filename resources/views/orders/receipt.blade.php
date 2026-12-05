@extends('layouts.app')

@section('content')
<div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-6">
        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-emerald-600">Order Confirmed</span>
                <h1 class="text-2xl font-extrabold text-slate-900">{{ $order->order_number }}</h1>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 uppercase">{{ $order->order_status }}</span>
        </div>

        <div class="space-y-3 text-sm">
            <div class="flex justify-between">
                <span class="text-slate-500">Product</span>
                <strong class="text-slate-900 text-right">{{ $order->product->title }}</strong>
            </div>
            @if($order->selected_size)
                <div class="flex justify-between">
                    <span class="text-slate-500">Selected Size</span>
                    <strong class="text-slate-900 uppercase">{{ $order->selected_size }}</strong>
                </div>
            @endif
            <div class="flex justify-between">
                <span class="text-slate-500">Quantity</span>
                <strong class="text-slate-900">{{ $order->quantity }}</strong>
            </div>
            <div class="flex justify-between">
                <span class="text-slate-500">Total Amount</span>
                <strong class="text-lg text-slate-900">&#8377;{{ number_format((float) $order->total_amount, 2) }}</strong>
            </div>
            <div class="flex justify-between">
                <span class="text-slate-500">Payment Method / Status</span>
                <strong class="uppercase text-slate-900">{{ $order->payment_method }} ({{ $order->payment_status }})</strong>
            </div>
            <div class="pt-3 border-t border-slate-100">
                <span class="text-xs text-slate-500 block">Delivery Details ({{ strtoupper($order->address_type ?? 'HOME') }})</span>
                <p class="text-slate-800 font-medium mt-0.5">{{ $order->buyer_name }} &bull; {{ $order->buyer_phone }}</p>
                <p class="text-slate-600 text-xs">{{ $order->shipping_address }}, {{ $order->city }}</p>
            </div>
        </div>

        <div class="flex flex-wrap gap-3 pt-2">
            <a href="{{ route('products.show', $order->product) }}" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold">Back to Product</a>
            <a href="{{ route('catalog.index') }}" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold">Continue Browsing</a>
        </div>
    </div>
</div>
@endsection
