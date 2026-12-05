@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">My Saved Wishlist</h1>
            <p class="text-sm text-slate-600 mt-1">Products and properties you saved to check availability or unlock later.</p>
        </div>
        <a href="{{ route('catalog.index') }}" class="text-sm font-semibold text-indigo-600 hover:underline">Browse More &rarr;</a>
    </div>

    @if($products->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 p-12 text-center space-y-3">
            <p class="text-slate-600 font-medium">Your wishlist is currently empty.</p>
            <a href="{{ route('catalog.index') }}" class="inline-block px-5 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-bold">Explore Products</a>
        </div>
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            @foreach($products as $product)
                @include('partials.product-card', ['product' => $product, 'wishlistIds' => $products->pluck('id')->toArray()])
            @endforeach
        </div>
        <div class="mt-8">{{ $products->links() }}</div>
    @endif
</div>
@endsection
