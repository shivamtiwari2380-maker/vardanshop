@extends('layouts.app')

@section('content')
<div class="max-w-md mx-auto px-4 py-12">
    <div class="bg-white rounded-2xl border border-gray-200 p-6 sm:p-8 shadow-sm">
        <h1 class="text-2xl font-extrabold text-[#7A003C]">Reset Password</h1>
        <p class="text-xs text-slate-600 mt-1 mb-6">Enter the 6-digit OTP sent to <strong>{{ $user->email }}</strong> (valid for 3 minutes) and your new password.</p>

        <form action="{{ route('password.update') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">6-Digit OTP *</label>
                <input type="text" name="otp" maxlength="6" required autofocus class="w-full px-4 py-2.5 text-center text-lg tracking-[0.3em] font-bold rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">New Password (min 8 chars) *</label>
                <input type="password" name="password" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Confirm New Password *</label>
                <input type="password" name="password_confirmation" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
            </div>

            <button type="submit" class="w-full py-3 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-bold text-sm transition">
                Verify OTP &amp; Update Password
            </button>
        </form>
    </div>
</div>
@endsection
