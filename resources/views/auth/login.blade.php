@extends('layouts.app')

@section('content')
<div class="max-w-md mx-auto px-4 py-10">
    <div class="bg-white rounded-2xl border border-gray-200 p-6 sm:p-8 shadow-sm">
        <div class="text-center mb-5">
            <img src="{{ asset('images/vardanN.png') }}" alt="VardanShop" class="w-12 h-12 mx-auto rounded-xl object-contain mb-2">
            <h1 class="text-2xl font-extrabold text-[#7A003C]">Login</h1>
            <p class="text-xs text-slate-500 mt-1">Sign in with your Email or Mobile Number</p>
        </div>

        <form action="{{ route('login') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Email or Mobile Number</label>
                <input type="text" name="login" value="{{ old('login', old('email')) }}" required autofocus placeholder="Enter Email or Mobile Number" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Password</label>
                <input type="password" name="password" required placeholder="Enter Password" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
            </div>

            <label class="inline-flex items-center gap-2 text-xs text-slate-600">
                <input type="checkbox" name="remember" class="rounded text-[#7A003C]"> Remember me
            </label>

            <button type="submit" class="w-full py-3 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-bold text-sm transition">
                Login
            </button>
        </form>

        <div class="flex items-center justify-between text-xs mt-5 pt-4 border-t border-gray-100">
            <a href="{{ route('password.forgot') }}" class="text-pink-600 font-bold hover:underline">Forgot Password?</a>
            <a href="{{ route('register') }}" class="text-[#7A003C] font-bold hover:text-pink-600 hover:underline">Register New User</a>
        </div>
    </div>
</div>
@endsection
