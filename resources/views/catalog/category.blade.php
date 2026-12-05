@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <nav class="text-xs text-slate-500 mb-4 flex items-center gap-2">
        <a href="{{ route('home') }}" class="hover:text-indigo-600">Home</a>
        <span>/</span>
        <span class="font-semibold text-slate-800">{{ $category->name }}</span>
        @if($activeSubcategory)
            <span>/</span>
            <span class="font-semibold text-indigo-700">{{ $activeSubcategory->name }}</span>
        @endif
    </nav>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 mb-8 shadow-sm">
        <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">{{ $category->name }}</h1>
        @if($category->description)
            <p class="text-sm text-slate-600 mt-1 max-w-3xl">{{ $category->description }}</p>
        @endif

        <div class="mt-5 flex flex-wrap gap-2">
            <a href="{{ route('category.show', $category) }}"
               class="px-3.5 py-2 rounded-xl text-xs font-bold border transition {{ !$activeSubcategory ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-indigo-300' }}">
                All {{ $category->name }}
            </a>
            @foreach($category->activeSubcategories as $sub)
                <a href="{{ route('category.show', [$category, 'subcategory' => $sub->slug]) }}"
                   class="px-3.5 py-2 rounded-xl text-xs font-bold border transition {{ $activeSubcategory?->id === $sub->id ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-indigo-300' }}">
                    {{ $sub->name }} ({{ $sub->products_count }})
                </a>
            @endforeach
        </div>
    </div>

    @if($products->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center">
            <p class="text-slate-600">No products in this subcategory yet.</p>
        </div>
    @else
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
            @foreach($products as $product)
                @include('partials.product-card', ['product' => $product, 'wishlistIds' => $wishlistIds])
            @endforeach
        </div>
        <div class="mt-8">
            {{ $products->links() }}
        </div>
    @endif
</div>
@endsection
