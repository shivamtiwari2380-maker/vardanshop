@extends('layouts.app')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
    {{-- Progress Steps --}}
    <div class="flex items-center justify-center gap-3 text-xs font-bold mb-8">
        <span class="px-3 py-1.5 rounded-full bg-indigo-600 text-white">1. Your Information</span>
        <span class="text-slate-400">&rarr;</span>
        <span class="px-3 py-1.5 rounded-full bg-slate-200 text-slate-600">2. Pay &#8377;{{ number_format($unlockPrice, 0) }}</span>
        <span class="text-slate-400">&rarr;</span>
        <span class="px-3 py-1.5 rounded-full bg-slate-200 text-slate-600">3. Full Seller Info Unlocked</span>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-12 gap-6">
        {{-- Left: Listing Summary + Unlock Fee --}}
        <div class="md:col-span-5 space-y-4">
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
                <img src="{{ $product->imageUrl() }}" alt="{{ $product->title }}" class="w-full h-44 object-cover">
                <div class="p-4 space-y-2">
                    <span class="text-[11px] font-bold text-indigo-600 uppercase">{{ $product->category?->name }} &rsaquo; {{ $product->subcategory?->name }}</span>
                    <h2 class="font-bold text-slate-900 text-base leading-snug">{{ $product->title }}</h2>
                    <p class="text-xs text-slate-500">Location: {{ $product->city }}, {{ $product->state }}</p>
                    <div class="pt-3 border-t border-slate-100 flex items-center justify-between">
                        <span class="text-xs text-slate-600 font-medium">Information Unlock Price</span>
                        <span class="text-2xl font-extrabold text-amber-600">&#8377;{{ number_format($unlockPrice, 0) }}</span>
                    </div>
                </div>
            </div>

            <div class="bg-slate-900 text-slate-200 rounded-2xl p-4 text-xs space-y-2">
                <p class="font-bold text-white">What unlocks after &#8377;{{ number_format($unlockPrice, 0) }} payment?</p>
                <ul class="space-y-1 text-slate-300">
                    <li>&#10003; Verified Seller / Owner Name &amp; Direct Phone</li>
                    <li>&#10003; Direct WhatsApp &amp; Email Contact</li>
                    <li>&#10003; Exact Shop / Warehouse / Property Address</li>
                    <li>&#10003; Tiered Wholesale Rates &amp; Full Deal Notes</li>
                </ul>
            </div>
        </div>

        {{-- Right: Pre-Payment Buyer Details Form --}}
        <div class="md:col-span-7 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
            <h1 class="text-xl font-extrabold text-slate-900">Enter Your Information Before Payment</h1>
            <p class="text-xs text-slate-600 mt-1 mb-5">Please share your contact &amp; requirement details before proceeding to the &#8377;{{ number_format($unlockPrice, 0) }} payment gateway.</p>

            <form action="{{ route('more-info.initiate', $product) }}" method="POST" class="space-y-4">
                @csrf

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Full Name *</label>
                    <input type="text" name="buyer_name" value="{{ old('buyer_name', $user?->name) }}" required placeholder="e.g. Amit Sharma" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-indigo-500 outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Mobile / WhatsApp Number *</label>
                        <input type="text" name="buyer_phone" value="{{ old('buyer_phone', $user?->phone) }}" required placeholder="+91-98XXXXXXXX" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-indigo-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Email Address *</label>
                        <input type="email" name="buyer_email" value="{{ old('buyer_email', $user?->email) }}" required placeholder="you@example.com" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-indigo-500 outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Your City</label>
                    <input type="text" name="buyer_city" value="{{ old('buyer_city', $user?->city) }}" placeholder="e.g. Delhi, Mumbai, Surat" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-indigo-500 outline-none">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Your Requirement / Quantity / Purpose *</label>
                    <textarea name="buyer_requirement" rows="3" required placeholder="e.g. Looking to buy 200 pieces wholesale or schedule a property visit this week." class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-indigo-500 outline-none">{{ old('buyer_requirement') }}</textarea>
                </div>

                <div class="bg-amber-50 border border-amber-200 rounded-xl p-3.5 flex items-center justify-between">
                    <span class="text-xs font-semibold text-amber-900">Payable Information Unlock Fee:</span>
                    <span class="text-lg font-extrabold text-amber-800">&#8377;{{ number_format($unlockPrice, 2) }}</span>
                </div>

                <button type="submit" class="w-full py-3.5 px-5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-sm shadow-sm transition">
                    Continue to Payment Gateway (&#8377;{{ number_format($unlockPrice, 0) }}) &rarr;
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
