@extends('layouts.app')

@section('content')
<div class="max-w-md mx-auto px-4 py-12">
    <div class="bg-white rounded-2xl border border-gray-200 p-6 sm:p-8 shadow-sm">
        <h1 class="text-2xl font-extrabold text-[#7A003C]">Forgot Password</h1>
        <p class="text-xs text-slate-600 mt-1 mb-6">Enter your registered email address. We'll send a 6-digit OTP valid for 3 minutes.</p>

        <form action="{{ route('password.email') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Email Address *</label>
                <input type="email" name="email" value="{{ old('email') }}" required autofocus class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-bold text-sm transition">
                Send Password Reset OTP
            </button>
        </form>

        <p class="text-xs text-center mt-4">
            <a href="{{ route('login') }}" class="text-pink-600 font-bold hover:underline">&larr; Back to Login</a>
        </p>
    </div>
</div>
@endsection
