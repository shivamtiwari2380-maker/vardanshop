@extends('layouts.app')

@push('structured_data')
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'WebSite',
    'name' => 'VardanShop',
    'url' => url('/'),
    'potentialAction' => [
        '@type' => 'SearchAction',
        'target' => route('catalog.index') . '?q={search_term_string}',
        'query-input' => 'required name=search_term_string',
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@endpush

@section('content')
    {{-- Single-Line Category Anchor Bar with Hover Subcategories Dropdown --}}
    <section class="bg-white border-b border-gray-200 shadow-sm relative z-30">
        <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8">
            <div class="flex items-center gap-1 sm:gap-2 overflow-x-auto no-scrollbar py-2.5" id="category-nav-bar">
                @foreach($categories as $category)
                    <div class="group relative shrink-0">
                        <a href="{{ route('category.show', $category) }}"
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold text-[#7A003C] hover:bg-pink-500 hover:text-white transition whitespace-nowrap">
                            <span>{{ $category->name }}</span>
                            @if($category->activeSubcategories->isNotEmpty())
                                <i class="fa-solid fa-chevron-down text-[10px] opacity-70"></i>
                            @endif
                        </a>

                        {{-- Hover Subcategories Menu --}}
                        @if($category->activeSubcategories->isNotEmpty())
                            <div class="hidden group-hover:block fixed sm:absolute left-3 sm:left-0 right-3 sm:right-auto top-auto mt-0.5 w-auto sm:w-64 bg-white border border-gray-200 rounded-xl shadow-xl py-2 z-50">
                                <div class="px-3.5 py-1.5 border-b border-gray-100 text-[11px] font-bold text-pink-600 uppercase">
                                    {{ $category->name }} Subcategories
                                </div>
                                @foreach($category->activeSubcategories as $sub)
                                    <a href="{{ route('catalog.index', ['category' => $category->slug, 'subcategory' => $sub->slug]) }}"
                                       class="flex items-center justify-between px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-pink-50 hover:text-pink-600 transition">
                                        <span>{{ $sub->name }}</span>
                                        <span class="text-[10px] text-slate-400">({{ $sub->products_count }})</span>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Auto-Playing 4-Image Hero Banner Slider / Carousel (Managed by Admin) --}}
    @if(isset($banners) && $banners->isNotEmpty())
    <section class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 pt-4">
        <div id="hero-banner-carousel" class="relative overflow-hidden rounded-2xl border border-gray-200 shadow-sm bg-[#7A003C]">
            <div id="hero-banner-track" class="flex transition-transform duration-500 ease-in-out">
                @foreach($banners as $idx => $banner)
                    <div class="w-full shrink-0 relative">
                        @if($banner->link_url)
                            <a href="{{ $banner->link_url }}" class="block relative">
                        @endif
                        <img src="{{ $banner->imageUrl() }}"
                             alt="{{ $banner->title ?? 'VardanShop Banner ' . ($idx + 1) }}"
                             class="w-full h-44 sm:h-64 md:h-80 object-cover">
                        @if($banner->title)
                            <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 via-black/30 to-transparent px-4 sm:px-8 py-4 sm:py-6">
                                <p class="text-white text-sm sm:text-xl font-extrabold drop-shadow">{{ $banner->title }}</p>
                            </div>
                        @endif
                        @if($banner->link_url)
                            </a>
                        @endif
                    </div>
                @endforeach
            </div>

            @if($banners->count() > 1)
                {{-- Prev / Next Controls --}}
                <button type="button" onclick="moveHeroSlide(-1)" aria-label="Previous banner"
                        class="absolute left-2 sm:left-3 top-1/2 -translate-y-1/2 w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-white/85 hover:bg-pink-500 text-[#7A003C] hover:text-white shadow flex items-center justify-center transition">
                    <i class="fa-solid fa-chevron-left text-xs sm:text-sm"></i>
                </button>
                <button type="button" onclick="moveHeroSlide(1)" aria-label="Next banner"
                        class="absolute right-2 sm:right-3 top-1/2 -translate-y-1/2 w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-white/85 hover:bg-pink-500 text-[#7A003C] hover:text-white shadow flex items-center justify-center transition">
                    <i class="fa-solid fa-chevron-right text-xs sm:text-sm"></i>
                </button>

                {{-- Indicator Dots --}}
                <div class="absolute bottom-2.5 left-1/2 -translate-x-1/2 flex items-center gap-1.5 bg-black/30 px-2.5 py-1 rounded-full">
                    @foreach($banners as $idx => $banner)
                        <button type="button" onclick="goToHeroSlide({{ $idx }})"
                                class="hero-dot w-2 h-2 rounded-full transition {{ $idx === 0 ? 'bg-white w-5' : 'bg-white/50' }}"
                                aria-label="Go to slide {{ $idx + 1 }}"></button>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <script>
        (function () {
            const totalSlides = {{ $banners->count() }};
            if (totalSlides <= 1) return;

            let currentSlide = 0;
            const track = document.getElementById('hero-banner-track');
            const dots = document.querySelectorAll('.hero-dot');

            function renderSlide() {
                if (!track) return;
                track.style.transform = `translateX(-${currentSlide * 100}%)`;
                dots.forEach((dot, idx) => {
                    dot.classList.toggle('bg-white', idx === currentSlide);
                    dot.classList.toggle('w-5', idx === currentSlide);
                    dot.classList.toggle('bg-white/50', idx !== currentSlide);
                });
            }

            window.moveHeroSlide = function (step) {
                currentSlide = (currentSlide + step + totalSlides) % totalSlides;
                renderSlide();
            };

            window.goToHeroSlide = function (index) {
                currentSlide = index;
                renderSlide();
            };

            // Auto slide every 3.5 seconds (Flipkart-style)
            setInterval(function () {
                currentSlide = (currentSlide + 1) % totalSlides;
                renderSlide();
            }, 3500);
        })();
    </script>
    @endif

    {{-- Flipkart-Style Swipeable Product Strip (Right Below Banner Slider) --}}
    @if($swipeProducts->isNotEmpty())
    <section class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 pt-6">
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h2 class="text-base sm:text-lg font-extrabold text-[#7A003C]">Trending Deals — Swipe &amp; Shop</h2>
                    <p class="text-[11px] text-slate-500">Top offers curated for you on VardanShop</p>
                </div>
                <a href="{{ route('catalog.index') }}" class="text-xs font-bold text-pink-600 hover:underline">View All &rarr;</a>
            </div>

            <div class="flex gap-3 sm:gap-4 overflow-x-auto snap-x pb-2 no-scrollbar">
                @foreach($swipeProducts as $sp)
                    @php
                        $sPrice = (float) ($sp->price ?? 0);
                        $sOld = (float) ($sp->old_price ?? 0);
                        $sDisc = $sp->discountPercent();
                    @endphp
                    <a href="{{ route('products.show', $sp) }}" class="snap-start shrink-0 w-36 sm:w-44 bg-white border border-gray-200 rounded-xl p-2.5 hover:border-pink-400 hover:shadow transition flex flex-col">
                        <div class="aspect-square rounded-lg bg-gray-50 overflow-hidden mb-2 relative">
                            <img src="{{ $sp->imageUrl() }}" alt="{{ $sp->title }}" class="w-full h-full object-cover" loading="lazy">
                            @if($sDisc > 0)
                                <span class="absolute top-1.5 left-1.5 px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[9px] font-bold">{{ $sDisc }}% OFF</span>
                            @endif
                        </div>
                        <span class="text-[10px] font-bold text-pink-600 truncate">{{ $sp->displayCompanyName() }}</span>
                        <h3 class="text-xs font-bold text-slate-900 line-clamp-1">{{ $sp->title }}</h3>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-xs sm:text-sm font-extrabold text-[#7A003C]">&#8377;{{ number_format($sPrice, 0) }}</span>
                            @if($sOld > $sPrice)
                                <span class="text-[10px] text-slate-400 line-through">&#8377;{{ number_format($sOld, 0) }}</span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    {{-- Available E-Commerce Products (4 per row on desktop, NO Real Estate here) --}}
    <section class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 pt-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h1 class="text-lg sm:text-2xl font-extrabold text-[#7A003C]">Available Products</h1>
                <p class="text-xs text-slate-500">Fashion, Electronics, FMCG, Furniture &amp; More — Direct from Verified Sellers</p>
            </div>
            <a href="{{ route('catalog.index', ['available_only' => 1]) }}" class="text-xs sm:text-sm font-bold text-pink-600 hover:underline">See All &rarr;</a>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
            @foreach($featuredProducts as $product)
                @include('partials.product-card', ['product' => $product, 'wishlistIds' => $wishlistIds])
            @endforeach
        </div>
    </section>

    {{-- Subcategories Strip (Single Line with Image + Name like Ethnic Wear, Western Dress) --}}
    @if($subcategoriesStrip->isNotEmpty())
    <section class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 pt-8">
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <h2 class="text-base sm:text-lg font-extrabold text-[#7A003C] mb-3">Shop by Subcategory</h2>
            <div class="flex items-stretch gap-3 sm:gap-4 overflow-x-auto no-scrollbar pb-1">
                @foreach($subcategoriesStrip as $sub)
                    <a href="{{ route('catalog.index', ['category' => $sub->category?->slug, 'subcategory' => $sub->slug]) }}"
                       class="shrink-0 w-24 sm:w-28 text-center group">
                        <div class="w-20 h-20 sm:w-24 sm:h-24 mx-auto rounded-2xl overflow-hidden border border-gray-200 group-hover:border-pink-500 shadow-sm bg-gray-50 transition">
                            <img src="{{ $sub->imageUrl() }}" alt="{{ $sub->name }}" class="w-full h-full object-cover group-hover:scale-105 transition duration-300" loading="lazy">
                        </div>
                        <span class="block mt-1.5 text-[11px] sm:text-xs font-bold text-slate-800 group-hover:text-pink-600 line-clamp-2 leading-tight">
                            {{ $sub->name }}
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    {{-- Company Brand Icons Marquee Strip (Right to Left, Admin-Managed) --}}
    @if(isset($brands) && $brands->isNotEmpty())
    <section class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 pt-5">
        <div class="bg-white rounded-2xl border border-gray-200 px-4 py-3 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <h2 class="text-xs sm:text-sm font-extrabold text-[#7A003C] uppercase tracking-wide">
                    <i class="fa-solid fa-award text-pink-500 mr-1.5"></i> Top Partner Brands
                </h2>
                <span class="text-[11px] text-slate-400">Trusted Companies</span>
            </div>
            <marquee behavior="scroll" direction="left" scrollamount="6" onmouseover="this.stop();" onmouseout="this.start();">
                <div class="inline-flex items-center gap-6 sm:gap-8 py-1">
                    @foreach($brands as $brand)
                        <a href="{{ route('catalog.index', ['q' => $brand->name]) }}"
                           class="inline-flex items-center gap-2.5 px-3.5 py-2 rounded-xl border border-gray-100 bg-gray-50 hover:border-pink-400 hover:bg-pink-50 transition shrink-0">
                            <img src="{{ $brand->imageUrl() }}" alt="{{ $brand->name }}" class="w-8 h-8 sm:w-9 sm:h-9 rounded-lg object-contain bg-white border border-gray-200 p-0.5">
                            <span class="text-xs sm:text-sm font-bold text-[#7A003C] whitespace-nowrap">{{ $brand->name }}</span>
                        </a>
                    @endforeach
                </div>
            </marquee>
        </div>
    </section>
    @endif

    {{-- Latest Products Grid --}}
    <section class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 pt-8 pb-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="text-lg sm:text-2xl font-extrabold text-[#7A003C]">Latest Arrivals</h2>
                <p class="text-xs text-slate-500">Freshly approved products ready for quick delivery</p>
            </div>
            <a href="{{ route('catalog.index') }}" class="text-xs sm:text-sm font-bold text-pink-600 hover:underline">Browse All &rarr;</a>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
            @foreach($latestProducts as $product)
                @include('partials.product-card', ['product' => $product, 'wishlistIds' => $wishlistIds])
            @endforeach
        </div>
    </section>
@endsection
