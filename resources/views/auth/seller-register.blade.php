@extends('layouts.app')

@section('content')
<div class="max-w-lg mx-auto px-4 py-10">
    <div class="bg-white rounded-2xl border border-gray-200 p-6 sm:p-8 shadow-sm">
        <div class="text-center mb-5">
            <img src="{{ asset('images/vardanN.png') }}" alt="VardanShop" class="w-12 h-12 mx-auto rounded-xl object-contain mb-2">
            <span class="inline-block px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold uppercase mb-1">Seller Registration</span>
            <h1 class="text-2xl font-extrabold text-[#7A003C]">Become a Seller on VardanShop</h1>
            <p class="text-xs text-slate-500 mt-1">Fill your business &amp; GST details. Once Super Admin accepts your request, you will receive an email confirmation and can log in.</p>
        </div>

        <form action="{{ route('seller.register.store') }}" method="POST" class="space-y-3.5 text-sm">
            @csrf

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Seller Full Name *</label>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g. Ramesh Kumar"
                       class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Company / Shop Name *</label>
                <input type="text" name="company_name" value="{{ old('company_name') }}" required placeholder="e.g. Ramesh Garments Pvt Ltd"
                       class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">GST Number *</label>
                    <input type="text" name="gst_number" value="{{ old('gst_number') }}" required placeholder="e.g. 07AABCU9603R1ZM"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 uppercase focus:border-pink-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Mobile Number *</label>
                    <input type="text" name="phone" value="{{ old('phone') }}" required placeholder="+91-98XXXXXXXX"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Business Email ID *</label>
                    <input type="email" name="email" value="{{ old('email') }}" required placeholder="seller@company.com"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">City *</label>
                    <input type="text" name="city" value="{{ old('city') }}" required placeholder="e.g. Surat / Delhi"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-extrabold text-[#7A003C]">Full Warehouse / Return Address *</span>
                    <span class="text-[11px] text-slate-500">Shown on product &amp; undelivered return slip</span>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Shop / Warehouse Address (Building, Street, Area) *</label>
                    <textarea name="address" rows="2" required placeholder="e.g. Plot 42, Textile Market, Ring Road"
                              class="w-full px-3.5 py-2 rounded-xl border border-gray-300 focus:border-pink-500 outline-none">{{ old('address') }}</textarea>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">District / State *</label>
                        <input type="text" name="district" value="{{ old('district') }}" required placeholder="e.g. Surat, Gujarat"
                               class="w-full px-3.5 py-2 rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Pincode *</label>
                        <input type="text" name="pincode" value="{{ old('pincode') }}" required maxlength="10" placeholder="e.g. 395002"
                               class="w-full px-3.5 py-2 rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Password (min 8 chars) *</label>
                    <input type="password" name="password" required placeholder="Create strong password"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Confirm Password *</label>
                    <input type="password" name="password_confirmation" required placeholder="Re-enter password"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
            </div>

            <button type="submit" class="w-full py-3 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-extrabold text-sm transition shadow-sm">
                Submit Seller Request
            </button>
        </form>

        <div class="text-center text-xs mt-5 pt-4 border-t border-gray-100 text-slate-600">
            Already an approved seller?
            <a href="{{ route('login') }}" class="text-pink-600 font-bold hover:underline">Login here</a>
        </div>
    </div>
</div>
@endsection
