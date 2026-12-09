@extends('layouts.app')

@section('content')
<div class="max-w-xl mx-auto px-4 py-8">
    <div class="bg-white rounded-2xl border border-gray-200 p-6 sm:p-8 shadow-sm">
        <h1 class="text-2xl font-extrabold text-[#7A003C]">Register New User</h1>
        <p class="text-xs text-slate-500 mt-1 mb-6">Create your VardanShop account. An OTP will be sent to your email (valid for 3 minutes).</p>

        <form action="{{ route('register') }}" method="POST" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Full Name *</label>
                    <input type="text" name="name" value="{{ old('name') }}" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Mobile Number *</label>
                    <input type="text" name="phone" value="{{ old('phone') }}" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Email Address *</label>
                    <input type="email" name="email" value="{{ old('email') }}" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Gender *</label>
                    <select name="gender" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                        <option value="">Select Gender</option>
                        <option value="male" @selected(old('gender') === 'male')>Male</option>
                        <option value="female" @selected(old('gender') === 'female')>Female</option>
                        <option value="other" @selected(old('gender') === 'other')>Other</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">City *</label>
                    <input type="text" name="city" value="{{ old('city') }}" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Pincode *</label>
                    <input type="text" name="pincode" value="{{ old('pincode') }}" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Full Address (House No / Street / Area) *</label>
                <textarea name="address" rows="2" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">{{ old('address') }}</textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Password (min 8 chars) *</label>
                    <input type="password" name="password" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Confirm Password *</label>
                    <input type="password" name="password_confirmation" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                </div>
            </div>

            <button type="submit" class="w-full py-3 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-bold text-sm transition">
                Register &amp; Send Email OTP
            </button>
        </form>

        <p class="text-xs text-center text-slate-600 mt-4">
            Already registered? <a href="{{ route('login') }}" class="text-pink-600 font-bold hover:underline">Login here</a>
        </p>
    </div>
</div>
@endsection
