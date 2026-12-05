@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">
                @if($activeSubcategory)
                    {{ $activeSubcategory->name }}
                @elseif($activeCategory)
                    {{ $activeCategory->name }}
                @else
                    Verified Product &amp; Wholesale Catalog
                @endif
            </h1>
            <p class="text-sm text-slate-600 mt-1">
                Showing {{ $products->total() }} verified listings &bull; Check live availability, compare prices, or Buy directly.
            </p>
        </div>
    </div>

    {{-- Filters Bar --}}
    <form action="{{ route('catalog.index') }}" method="GET" class="bg-white rounded-2xl border border-slate-200 p-4 mb-8 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 shadow-sm">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Keyword, brand, fabric, or city..." class="px-3 py-2 text-sm rounded-xl border border-slate-300 focus:border-sky-500 outline-none">

        <select name="category" onchange="this.form.submit()" class="px-3 py-2 text-sm rounded-xl border border-slate-300 focus:border-indigo-500 outline-none">
            <option value="">All Categories</option>
            @foreach($categories as $cat)
                <option value="{{ $cat->slug }}" @selected(request('category') === $cat->slug)>{{ $cat->name }}</option>
            @endforeach
        </select>

        <select name="subcategory" class="px-3 py-2 text-sm rounded-xl border border-slate-300 focus:border-indigo-500 outline-none">
            <option value="">All Subcategories</option>
            @foreach($categories as $cat)
                @if(!$activeCategory || $activeCategory->id === $cat->id)
                    @foreach($cat->activeSubcategories as $sub)
                        <option value="{{ $sub->slug }}" @selected(request('subcategory') === $sub->slug)>{{ $sub->name }}</option>
                    @endforeach
                @endif
            @endforeach
        </select>

        <select name="sort" class="px-3 py-2 text-sm rounded-xl border border-slate-300 focus:border-indigo-500 outline-none">
            <option value="">Sort: Featured</option>
            <option value="popular" @selected(request('sort') === 'popular')>Most Viewed</option>
            <option value="price_asc" @selected(request('sort') === 'price_asc')>Price: Low to High</option>
            <option value="price_desc" @selected(request('sort') === 'price_desc')>Price: High to Low</option>
        </select>

        <label class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer">
            <input type="checkbox" name="available_only" value="1" @checked(request()->boolean('available_only')) class="rounded text-emerald-600">
            Available Stock Only
        </label>

        <div class="flex gap-2">
            <button type="submit" class="flex-1 px-4 py-2 rounded-xl bg-[#0B1F4D] hover:bg-sky-500 text-white text-sm font-bold transition">Filter</button>
            <a href="{{ route('catalog.index') }}" class="px-3 py-2 rounded-xl border border-slate-300 text-slate-600 hover:bg-slate-100 text-sm">Reset</a>
        </div>
    </form>

    @if($products->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 p-8 sm:p-10 text-center mb-8">
            <p class="text-slate-700 font-bold text-base">
                @if(request('q'))
                    Exact product &ldquo;{{ request('q') }}&rdquo; is currently not available.
                @else
                    No exact matching listings found.
                @endif
            </p>
            <p class="text-xs text-slate-500 mt-1">Check out similar &amp; recommended products available on VardanStore below!</p>
            <a href="{{ route('catalog.index') }}" class="inline-block mt-3 text-sm font-semibold text-sky-600 hover:underline">Clear all filters</a>
        </div>

        @if(isset($similarProducts) && $similarProducts->isNotEmpty())
            <div class="mb-4">
                <h2 class="text-lg sm:text-xl font-extrabold text-[#0B1F4D]">Similar &amp; Recommended Products</h2>
                <p class="text-xs text-slate-500">Top matching alternatives you might like</p>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
                @foreach($similarProducts as $product)
                    @include('partials.product-card', ['product' => $product, 'wishlistIds' => $wishlistIds])
                @endforeach
            </div>
        @endif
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
