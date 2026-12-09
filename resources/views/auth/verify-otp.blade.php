@extends('layouts.app')

@section('content')
<div class="max-w-md mx-auto px-4 py-12">
    <div class="bg-white rounded-2xl border border-gray-200 p-6 sm:p-8 shadow-sm">
        <h1 class="text-2xl font-extrabold text-[#7A003C]">Verify Email OTP</h1>
        <p class="text-xs text-slate-600 mt-1 mb-6">
            We sent a 6-digit OTP to <strong>{{ $user->email }}</strong>. Enter it below within <strong>3 minutes</strong>.
        </p>

        <form action="{{ route('otp.verify') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">6-Digit OTP *</label>
                <input type="text" name="otp" maxlength="6" required autofocus placeholder="123456" class="w-full px-4 py-3 text-center text-xl tracking-[0.4em] font-extrabold rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
            </div>

            <button type="submit" class="w-full py-3 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-bold text-sm transition">
                Verify OTP &amp; Continue
            </button>
        </form>

        <form action="{{ route('otp.resend') }}" method="POST" class="mt-4 text-center">
            @csrf
            <button type="submit" class="text-xs font-bold text-pink-600 hover:underline">Didn't receive OTP? Resend OTP</button>
        </form>
    </div>
</div>
@endsection
