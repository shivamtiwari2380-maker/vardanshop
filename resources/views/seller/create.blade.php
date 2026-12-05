@extends('layouts.app')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 shadow-sm">
        <div class="mb-6">
            <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold">100% Free for Sellers &amp; Wholesalers</span>
            <h1 class="text-2xl font-extrabold text-slate-900 mt-2">Upload Product / Wholesale Stock / Property</h1>
            <p class="text-xs text-slate-600 mt-1">Consumers can view availability &amp; photos for free, and pay to unlock your protected contact &amp; deal details.</p>
        </div>

        <form action="{{ route('seller.listings.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @include('seller._form')
            <div class="flex justify-end gap-3 pt-2">
                <a href="{{ route('seller.dashboard') }}" class="px-5 py-3 rounded-xl border border-slate-300 text-slate-700 text-sm font-bold">Cancel</a>
                <button type="submit" class="px-6 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-extrabold shadow-sm">Publish Listing for Free</button>
            </div>
        </form>
    </div>
</div>
@endsection
