@extends('layouts.app')

@section('content')
<div class="max-w-md mx-auto px-4 py-12">
    <div class="bg-white rounded-2xl border border-indigo-200 p-6 sm:p-8 shadow-sm">
        <span class="inline-block px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-bold uppercase tracking-wider mb-2">
            Verified Wholesaler Portal
        </span>
        <h1 class="text-2xl font-extrabold text-slate-900">Wholesaler Login</h1>
        <p class="text-xs text-slate-500 mt-1 mb-6">Log in using the Wholesaler Email ID &amp; Password created for you by the Super Admin.</p>

        <form action="{{ route('wholesaler.login.submit') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Wholesaler Email ID</label>
                <input type="email" name="email" value="{{ old('email') }}" required autofocus placeholder="wholesaler@example.com" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-indigo-500 outline-none">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Password</label>
                <input type="password" name="password" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-indigo-500 outline-none">
            </div>
            <label class="inline-flex items-center gap-2 text-xs text-slate-600">
                <input type="checkbox" name="remember" class="rounded text-indigo-600"> Remember me
            </label>
            <button type="submit" class="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm shadow-sm">
                Login to Wholesaler Dashboard
            </button>
        </form>

        <p class="text-[11px] text-center text-slate-500 mt-5">
            Don't have a Wholesaler ID? Only Super Admin can create Wholesaler accounts.
            <a href="{{ route('login') }}" class="block mt-1 text-indigo-600 font-semibold hover:underline">Go to Super Admin / User Login &rarr;</a>
        </p>
    </div>
</div>
@endsection
