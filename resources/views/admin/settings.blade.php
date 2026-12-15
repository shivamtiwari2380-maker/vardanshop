@extends('admin.layout')

@section('admin_content')
<div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm max-w-4xl">
    <h2 class="text-lg font-extrabold text-slate-900 mb-4">Platform Pricing, Payment Gateway &amp; SEO Settings</h2>

    <form action="{{ route('admin.settings.update') }}" method="POST" class="space-y-5 text-xs">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="font-bold text-slate-700 block mb-1">Site Name *</label>
                <input type="text" name="site_name" value="{{ $settings['site_name'] ?? 'VardanShop' }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300">
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Site Tagline *</label>
                <input type="text" name="site_tagline" value="{{ $settings['site_tagline'] ?? '' }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300">
                <input type="hidden" name="default_unlock_price" value="{{ $settings['default_unlock_price'] ?? '100' }}">
            </div>
        </div>

        <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-3">
            <h3 class="font-bold text-slate-900 text-sm">Payment Gateway Configuration</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Gateway Mode</label>
                    <select name="payment_mode" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
                        <option value="demo" @selected(($settings['payment_mode'] ?? 'demo') === 'demo')>Demo / Test Gateway (Instant)</option>
                        <option value="razorpay" @selected(($settings['payment_mode'] ?? 'demo') === 'razorpay')>Razorpay Live / Test API</option>
                    </select>
                </div>
                <div class="p-3 rounded-xl border border-slate-200 bg-white flex flex-col justify-center">
                    <span class="font-bold text-slate-700 block mb-0.5">Razorpay API &amp; Webhook Secrets</span>
                    <span class="text-[11px] {{ config('services.razorpay.key') && config('services.razorpay.secret') ? 'text-emerald-700 font-semibold' : 'text-amber-700 font-semibold' }}">
                        {{ config('services.razorpay.key') && config('services.razorpay.secret')
                            ? 'Configured securely via server .env (RAZORPAY_KEY, RAZORPAY_SECRET, RAZORPAY_WEBHOOK_SECRET)'
                            : 'Managed strictly in server .env (never stored in database)' }}
                    </span>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="font-bold text-slate-700 block mb-1">Auto-Approve Seller Listings</label>
                <select name="auto_approve_listings" class="w-full px-3 py-2.5 rounded-xl border border-slate-300">
                    <option value="1" @selected(($settings['auto_approve_listings'] ?? '1') === '1')>Yes (Publish Immediately)</option>
                    <option value="0" @selected(($settings['auto_approve_listings'] ?? '1') === '0')>No (Require Admin Review)</option>
                </select>
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Support Email</label>
                <input type="email" name="contact_email" value="{{ $settings['contact_email'] ?? 'support@infobazaar.test' }}" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300">
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Support Phone</label>
                <input type="text" name="contact_phone" value="{{ $settings['contact_phone'] ?? '+91-98765-43210' }}" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300">
            </div>
        </div>

        <div class="bg-pink-50/50 border border-pink-200 rounded-2xl p-4 space-y-3">
            <h3 class="font-bold text-indigo-950 text-sm">Global SEO Default Meta Tags</h3>
            <input type="text" name="default_meta_title" value="{{ $settings['default_meta_title'] ?? '' }}" required placeholder="Default Meta Title" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
            <textarea name="default_meta_description" rows="2" required placeholder="Default Meta Description" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">{{ $settings['default_meta_description'] ?? '' }}</textarea>
            <input type="text" name="default_meta_keywords" value="{{ $settings['default_meta_keywords'] ?? '' }}" placeholder="Default Meta Keywords" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
        </div>

        <button type="submit" class="px-6 py-3 rounded-xl bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm shadow-sm">Save All Settings</button>
    </form>
</div>
@endsection
