@extends('layouts.app')

@push('structured_data')
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'Product',
    'name' => $product->title,
    'description' => $product->seo_description,
    'image' => $product->allImageUrls(),
    'brand' => ['@type' => 'Brand', 'name' => $product->displayCompanyName()],
    'offers' => [
        '@type' => 'Offer',
        'priceCurrency' => 'INR',
        'price' => (float) ($product->price ?? 0),
        'availability' => $product->inStock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'url' => route('products.show', $product),
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
</script>
@endpush

@section('content')
@php
    $images = $product->allImageUrls();
    $unitPrice = (float) ($product->price ?? 0);
    $oldPrice = (float) ($product->old_price ?? 0);
    $discount = $product->discountPercent();
    $inStock = $product->inStock();
    $deliveryDays = (int) ($product->delivery_days ?? 4);
    $deliveryDate = now()->addDays($deliveryDays)->format('D, d M');
    $qty = $defaultQty ?? 1;
    $availableSizes = is_array($product->sizes) ? array_values(array_filter($product->sizes)) : [];
    $defaultSize = $availableSizes[0] ?? '';
    $availableColors = $product->availableColors();
    $defaultColor = $availableColors[0] ?? '';
    $presetColors = \App\Models\Product::presetColors();
    $angleLabels = ['Front', 'Back', 'Right', 'Left'];
@endphp
<div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-10">
    {{-- Breadcrumbs --}}
    <nav class="text-xs text-slate-500 flex flex-wrap items-center gap-2">
        <a href="{{ route('home') }}" class="hover:text-pink-600">Home</a>
        <span>/</span>
        <a href="{{ route('category.show', $product->category) }}" class="hover:text-pink-600">{{ $product->category?->name }}</a>
        <span>/</span>
        <a href="{{ route('catalog.index', ['category' => $product->category?->slug, 'subcategory' => $product->subcategory?->slug]) }}" class="hover:text-pink-600">{{ $product->subcategory?->name }}</a>
        <span>/</span>
        <span class="text-slate-800 font-semibold truncate max-w-xs">{{ $product->title }}</span>
    </nav>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 sm:gap-8">
        {{-- Left Column: Up to 4 Seller Images + Add to Cart & Buy Buttons right below --}}
        <div class="lg:col-span-5 space-y-4">
            <div class="bg-white rounded-2xl border border-gray-200 p-3 shadow-sm">
                <div class="relative aspect-square rounded-xl overflow-hidden bg-gray-50">
                    <img id="main-product-image" src="{{ $images[0] }}" alt="{{ $product->title }}" class="w-full h-full object-cover">
                    @if(!$inStock)
                        <span class="absolute top-3 left-3 px-3 py-1 rounded-lg bg-rose-600 text-white text-xs font-bold">Out of Stock</span>
                    @elseif($discount > 0)
                        <span class="absolute top-3 left-3 px-3 py-1 rounded-lg bg-emerald-600 text-white text-xs font-bold">{{ $discount }}% OFF</span>
                    @endif
                    <button type="button" onclick="toggleWishlist('{{ $product->slug }}', this)" class="absolute top-3 right-3 w-10 h-10 rounded-full border shadow flex items-center justify-center {{ $isWishlisted ? 'text-rose-600 border-rose-300 bg-rose-50' : 'text-slate-500 border-gray-200 bg-white hover:text-rose-600' }}">
                        <i class="{{ $isWishlisted ? 'fa-solid' : 'fa-regular' }} fa-heart text-lg"></i>
                    </button>
                </div>

                {{-- Thumbnails for up to 4 angle images (Front, Back, Right, Left) --}}
                @if(count($images) > 1)
                    <div class="grid grid-cols-4 gap-2 mt-3">
                        @foreach($images as $idx => $imgUrl)
                            <button type="button" onclick="selectProductImage('{{ $imgUrl }}', this)"
                                    class="product-thumb-btn relative aspect-square rounded-xl overflow-hidden border-2 {{ $idx === 0 ? 'border-[#7A003C]' : 'border-gray-200' }} hover:border-pink-500 transition">
                                <img src="{{ $imgUrl }}" alt="{{ $angleLabels[$idx] ?? 'View ' . ($idx + 1) }} view" class="w-full h-full object-cover">
                                <span class="absolute inset-x-0 bottom-0 bg-black/55 text-white text-[9px] font-bold py-0.5 text-center">
                                    {{ $angleLabels[$idx] ?? 'View ' . ($idx + 1) }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Size Selector + Quantity + Add to Cart & Buy Now --}}
            @if($inStock)
                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm space-y-3">
                    @if(!empty($availableSizes))
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-700">Select Size</span>
                                <span id="detail-size-label" class="text-xs font-extrabold text-pink-600 uppercase">{{ $defaultSize }}</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @foreach($availableSizes as $sz)
                                    <button type="button"
                                            onclick="selectProductSize('{{ $sz }}', this)"
                                            class="product-size-pill px-3.5 py-1.5 rounded-xl border-2 text-xs font-extrabold uppercase transition {{ $sz === $defaultSize ? 'border-[#7A003C] bg-[#7A003C] text-white' : 'border-gray-300 bg-white text-[#7A003C] hover:border-pink-500' }}">
                                        {{ $sz }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if(!empty($availableColors))
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-700">Select Color</span>
                                <span id="detail-color-label" class="text-xs font-extrabold text-pink-600">{{ $defaultColor }}</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @foreach($availableColors as $clr)
                                    @php $clrHex = $presetColors[$clr] ?? null; @endphp
                                    <button type="button"
                                            onclick='selectProductColor(@json($clr), this)'
                                            class="product-color-pill inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border-2 text-xs font-extrabold transition {{ $clr === $defaultColor ? 'border-[#7A003C] bg-[#7A003C] text-white' : 'border-gray-300 bg-white text-slate-800 hover:border-pink-500' }}">
                                        @if($clrHex)
                                            <span class="w-3 h-3 rounded-full border border-gray-300 shrink-0" style="background-color: {{ $clrHex }};"></span>
                                        @endif
                                        <span>{{ $clr }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-700">Select Quantity</span>
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="updateDetailQty(-1)" class="w-8 h-8 rounded-lg border border-gray-300 font-bold text-[#7A003C] hover:bg-pink-500 hover:text-white">-</button>
                            <span id="detail-qty-display" class="w-8 text-center font-extrabold text-sm">{{ $qty }}</span>
                            <button type="button" onclick="updateDetailQty(1)" class="w-8 h-8 rounded-lg border border-gray-300 font-bold text-[#7A003C] hover:bg-pink-500 hover:text-white">+</button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <form action="{{ route('cart.add', $product) }}" method="POST" onsubmit="addToCartFromCard(this, event)">
                            @csrf
                            <input type="hidden" name="quantity" id="detail-cart-qty" value="{{ $qty }}">
                            <input type="hidden" name="selected_size" id="detail-cart-size" value="{{ $defaultSize }}">
                            <input type="hidden" name="selected_color" id="detail-cart-color" value="{{ $defaultColor }}">
                            <button type="submit" class="w-full py-3.5 px-4 rounded-xl border-2 border-[#7A003C] text-[#7A003C] hover:bg-pink-500 hover:border-pink-500 hover:text-white font-extrabold text-sm transition flex items-center justify-center gap-2">
                                <i class="fa-solid fa-cart-plus"></i> Add to Cart
                            </button>
                        </form>

                        <a id="detail-buy-link" href="{{ route('buy.show', $product) }}?qty={{ $qty }}{{ $defaultSize ? '&size=' . urlencode($defaultSize) : '' }}{{ $defaultColor ? '&color=' . urlencode($defaultColor) : '' }}"
                           data-base-href="{{ route('buy.show', $product) }}"
                           class="w-full py-3.5 px-4 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-extrabold text-sm shadow transition flex items-center justify-center gap-2">
                            <i class="fa-solid fa-bolt"></i> Buy Now
                        </a>
                    </div>
                </div>
            @else
                <div class="bg-rose-50 border border-rose-200 rounded-2xl p-4 text-center text-rose-700 font-bold text-sm">
                    Currently Out of Stock
                </div>
            @endif
        </div>

        {{-- Right Column: Details, Price/Discount, Meesho Rating, Trust Badges, Highlights, Sold By, Delivery --}}
        <div class="lg:col-span-7 space-y-5">
            <div class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-sm space-y-4">
                <div>
                    <span class="text-xs font-bold uppercase tracking-wider text-pink-600">{{ $product->displayCompanyName() }}</span>
                    <h1 class="text-xl sm:text-3xl font-extrabold text-slate-900 mt-1 leading-tight">{{ $product->title }}</h1>
                </div>

                {{-- Price + Strikethrough Old Price + Discount --}}
                <div class="flex flex-wrap items-baseline gap-3 pb-3 border-b border-gray-100">
                    <span id="detail-price-display" class="text-3xl font-extrabold text-[#7A003C]">&#8377;{{ number_format($unitPrice * $qty, 0) }}</span>
                    @if($oldPrice > $unitPrice)
                        <span id="detail-old-price-display" class="text-lg text-slate-400 line-through">&#8377;{{ number_format($oldPrice * $qty, 0) }}</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-extrabold">{{ $discount }}% off</span>
                    @endif
                </div>

                {{-- Meesho-Style Rating & Reviews Badge --}}
                @if($product->show_reviews)
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-600 text-white text-sm font-extrabold">
                            {{ number_format((float) $product->rating_avg, 1) }} <i class="fa-solid fa-star text-xs"></i>
                        </span>
                        <span class="text-xs sm:text-sm text-slate-600 font-semibold">
                            {{ $product->reviews_count > 0 ? $product->reviews_count . ' Ratings & Reviews' : 'Verified Product Rating' }}
                        </span>
                    </div>
                @endif

                {{-- Three Meesho-style Trust Badges: Original Brand, Authorized/Verified Seller & Return Policy (Mobile Responsive, Zero Overflow) --}}
                <div class="grid grid-cols-3 gap-1.5 sm:gap-2.5 pt-1">
                    <div class="flex flex-col sm:flex-row items-center sm:items-center text-center sm:text-left gap-1.5 sm:gap-2 p-2 sm:p-3 rounded-xl bg-pink-50 border border-pink-200 min-w-0">
                        <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-[#7A003C] text-white flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-certificate text-[11px] sm:text-xs"></i>
                        </div>
                        <div class="min-w-0 w-full">
                            <span class="text-[11px] sm:text-xs font-extrabold text-[#7A003C] block leading-tight break-words">Original Brand</span>
                            <span class="text-[10px] text-slate-600 hidden sm:block">100% Genuine</span>
                        </div>
                    </div>
                    <div class="flex flex-col sm:flex-row items-center sm:items-center text-center sm:text-left gap-1.5 sm:gap-2 p-2 sm:p-3 rounded-xl bg-pink-50 border border-pink-200 min-w-0">
                        <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-pink-600 text-white flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-user-check text-[11px] sm:text-xs"></i>
                        </div>
                        <div class="min-w-0 w-full">
                            <span class="text-[11px] sm:text-xs font-extrabold text-[#7A003C] block leading-tight break-words">Verified Seller</span>
                            <span class="text-[10px] text-slate-600 hidden sm:block">Authorized</span>
                        </div>
                    </div>
                    @if($product->isReturnable())
                        <div class="flex flex-col sm:flex-row items-center sm:items-center text-center sm:text-left gap-1.5 sm:gap-2 p-2 sm:p-3 rounded-xl bg-pink-50 border border-pink-200 min-w-0">
                            <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-emerald-600 text-white flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-rotate-left text-[11px] sm:text-xs"></i>
                            </div>
                            <div class="min-w-0 w-full">
                                <span class="text-[11px] sm:text-xs font-extrabold text-[#7A003C] block leading-tight break-words">Easy Returns</span>
                                <span class="text-[10px] text-emerald-700 font-bold hidden sm:block">{{ $product->return_days }}-Day Return Policy</span>
                            </div>
                        </div>
                    @else
                        <div class="flex flex-col sm:flex-row items-center sm:items-center text-center sm:text-left gap-1.5 sm:gap-2 p-2 sm:p-3 rounded-xl bg-rose-50 border border-rose-200 min-w-0">
                            <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-rose-600 text-white flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-ban text-[11px] sm:text-xs"></i>
                            </div>
                            <div class="min-w-0 w-full">
                                <span class="text-[11px] sm:text-xs font-extrabold text-rose-700 block leading-tight break-words">Not Returnable</span>
                                <span class="text-[10px] text-rose-600 hidden sm:block">No Return Item</span>
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Expected Delivery Date / Days + Return Policy + Optional Address Link --}}
                <div class="flex items-center justify-between gap-3 p-3.5 rounded-xl bg-gray-50 border border-gray-200 text-xs sm:text-sm">
                    <div class="flex items-center gap-3">
                        <i class="fa-solid fa-truck-fast text-[#7A003C] text-lg"></i>
                        <div>
                            <span class="font-bold text-slate-900">Order delivered in {{ $deliveryDays }} days</span>
                            <span class="text-slate-600 block text-xs">Expected delivery by <strong>{{ $deliveryDate }}</strong></span>
                            <span class="block text-xs mt-0.5 {{ $product->isReturnable() ? 'text-emerald-700 font-bold' : 'text-rose-600 font-bold' }}">
                                <i class="fa-solid {{ $product->isReturnable() ? 'fa-rotate-left' : 'fa-circle-xmark' }} mr-1"></i>
                                @if($product->isReturnable())
                                    Returnable within {{ $product->return_days }} days after delivery
                                @else
                                    Not Returnable (Final Sale)
                                @endif
                            </span>
                        </div>
                    </div>
                    <a id="detail-address-link" href="{{ route('buy.show', $product) }}?qty={{ $qty }}{{ $defaultSize ? '&size=' . urlencode($defaultSize) : '' }}{{ $defaultColor ? '&color=' . urlencode($defaultColor) : '' }}"
                       data-base-href="{{ route('buy.show', $product) }}"
                       class="text-xs font-bold text-pink-600 hover:underline shrink-0">
                        Enter Delivery Address &rarr;
                    </a>
                </div>

                {{-- Clothes & Product Specifications Provided by Seller --}}
                @if($product->material || $product->color || $product->sleeve_pattern || $product->fit_shape || !empty($availableSizes))
                    <div class="p-3.5 rounded-xl bg-white border border-gray-200 space-y-2">
                        <h3 class="text-xs font-extrabold uppercase tracking-wider text-[#7A003C]">Product Specifications</h3>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 text-xs">
                            @if(!empty($availableSizes))
                                <div class="p-2 rounded-lg bg-gray-50">
                                    <span class="text-slate-500 block text-[11px]">Available Sizes</span>
                                    <strong class="text-slate-900 uppercase">{{ implode(', ', $availableSizes) }}</strong>
                                </div>
                            @endif
                            @if($product->material)
                                <div class="p-2 rounded-lg bg-gray-50">
                                    <span class="text-slate-500 block text-[11px]">Fabric / Material</span>
                                    <strong class="text-slate-900">{{ $product->material }}</strong>
                                </div>
                            @endif
                            @if($product->color)
                                <div class="p-2 rounded-lg bg-gray-50">
                                    <span class="text-slate-500 block text-[11px]">Color</span>
                                    <strong class="text-slate-900">{{ $product->color }}</strong>
                                </div>
                            @endif
                            @if($product->sleeve_pattern)
                                <div class="p-2 rounded-lg bg-gray-50">
                                    <span class="text-slate-500 block text-[11px]">Sleeve / Pattern</span>
                                    <strong class="text-slate-900">{{ $product->sleeve_pattern }}</strong>
                                </div>
                            @endif
                            @if($product->fit_shape)
                                <div class="p-2 rounded-lg bg-gray-50">
                                    <span class="text-slate-500 block text-[11px]">Fit / Shape</span>
                                    <strong class="text-slate-900">{{ $product->fit_shape }}</strong>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- Sold By Company & Owner Name --}}
                <div class="flex items-center justify-between p-3.5 rounded-xl bg-white border border-gray-200 text-xs sm:text-sm">
                    <div>
                        {{-- <span class="text-slate-500 text-xs block">Sold By (Owner: {{ $product->seller_contact_name ?: ($product->user?->name ?: $product->displayCompanyName()) }})</span> --}}
                        <strong class="text-[#7A003C] text-sm sm:text-base">{{ $product->displayCompanyName() }}</strong>
                    </div>
                    <span class="px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-bold border border-emerald-200">
                        <i class="fa-solid fa-shield-check mr-1"></i>Verified Seller
                    </span>
                </div>
            </div>

            {{-- Product Highlights (All Seller Details) --}}
            @if($product->highlights)
                <div class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-sm space-y-2.5">
                    <h2 class="text-base font-extrabold text-[#7A003C]">Product Highlights</h2>
                    <ul class="space-y-1.5 text-sm text-slate-700 list-disc pl-5">
                        @foreach(preg_split('/\r\n|\r|\n/', trim($product->highlights)) as $line)
                            @if(trim($line) !== '')
                                <li>{{ trim($line) }}</li>
                            @endif
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Full Product Description --}}
            <div class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-sm space-y-2">
                <h2 class="text-base font-extrabold text-[#7A003C]">Product Description</h2>
                <p class="text-sm text-slate-700 leading-relaxed whitespace-pre-line">{{ $product->public_summary }}</p>
            </div>

            {{-- Customer Reviews (Seller Controlled) --}}
            @if($product->show_reviews || $canModerateReviews)
                <div class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-sm space-y-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-extrabold text-[#7A003C]">Ratings &amp; Customer Reviews</h2>
                        @if($canModerateReviews)
                            <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full {{ $product->show_reviews ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                {{ $product->show_reviews ? 'Reviews Visible to Buyers' : 'Reviews Hidden by Seller' }}
                            </span>
                        @endif
                    </div>

                    @forelse($reviews as $rev)
                        <div class="p-3.5 rounded-xl border border-gray-100 bg-gray-50 text-xs space-y-1.5">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded bg-emerald-600 text-white font-bold">{{ $rev->rating }} <i class="fa-solid fa-star text-[9px]"></i></span>
                                    <strong class="text-slate-900">{{ $rev->reviewer_name }}</strong>
                                    @if($rev->created_at)
                                        <span class="text-[10px] text-slate-400">{{ $rev->created_at->format('d M Y') }}</span>
                                    @endif
                                </div>
                                @if($canModerateReviews)
                                    <form action="{{ route('reviews.toggle', $rev) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="text-[11px] font-bold {{ $rev->is_visible ? 'text-rose-600' : 'text-emerald-600' }} hover:underline">
                                            {{ $rev->is_visible ? 'Hide Review' : 'Show Review' }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                            <p class="text-slate-700">{{ $rev->comment }}</p>
                            @if($rev->imageUrl())
                                <div class="pt-1">
                                    <a href="{{ $rev->imageUrl() }}" target="_blank" title="View full review image">
                                        <img src="{{ $rev->imageUrl() }}" alt="Review photo by {{ $rev->reviewer_name }}" class="w-20 h-20 rounded-xl object-cover border border-gray-200 hover:border-pink-500 transition">
                                    </a>
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-slate-500">No written reviews yet. Be the first to review this product!</p>
                    @endforelse

                    @auth
                        <form action="{{ route('reviews.store', $product) }}" method="POST" enctype="multipart/form-data" class="pt-3 border-t border-gray-100 space-y-3">
                            @csrf
                            <div class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                                <select name="rating" class="px-3 py-2 text-xs rounded-xl border border-gray-300 font-bold">
                                    <option value="5">5 ★ Excellent</option>
                                    <option value="4">4 ★ Very Good</option>
                                    <option value="3">3 ★ Good</option>
                                    <option value="2">2 ★ Fair</option>
                                    <option value="1">1 ★ Poor</option>
                                </select>
                                <input type="text" name="comment" required placeholder="Write your review..." class="sm:col-span-3 px-3 py-2 text-xs rounded-xl border border-gray-300">
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <label class="text-xs text-slate-600 flex items-center gap-2">
                                    <span class="font-bold text-[#7A003C]"><i class="fa-regular fa-image mr-1"></i>Product Photo (Optional):</span>
                                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="text-[11px]">
                                </label>
                                <button type="submit" class="px-4 py-2 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white text-xs font-bold transition">Submit Review</button>
                            </div>
                        </form>
                    @endauth
                </div>
            @endif
        </div>
    </div>

    {{-- Similar Products --}}
    @if($relatedProducts->isNotEmpty())
        <section>
            <h2 class="text-lg sm:text-xl font-extrabold text-[#7A003C] mb-4">Similar Products</h2>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
                @foreach($relatedProducts as $rel)
                    @include('partials.product-card', ['product' => $rel, 'wishlistIds' => $wishlistIds])
                @endforeach
            </div>
        </section>
    @endif

    {{-- More From This Company --}}
    @if($companyProducts->isNotEmpty())
        <section>
            <h2 class="text-lg sm:text-xl font-extrabold text-[#7A003C] mb-4">More from {{ $product->displayCompanyName() }}</h2>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
                @foreach($companyProducts as $cp)
                    @include('partials.product-card', ['product' => $cp, 'wishlistIds' => $wishlistIds])
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
    const detailUnitPrice = {{ $unitPrice }};
    const detailOldPrice = {{ $oldPrice }};
    let detailSelectedSize = @json($defaultSize);
    let detailSelectedColor = @json($defaultColor);
    let detailSelectedQty = {{ $qty }};

    function selectProductImage(url, btn) {
        const mainImg = document.getElementById('main-product-image');
        if (mainImg) mainImg.src = url;
        document.querySelectorAll('.product-thumb-btn').forEach(function (el) {
            el.classList.remove('border-[#7A003C]');
            el.classList.add('border-gray-200');
        });
        if (btn) {
            btn.classList.remove('border-gray-200');
            btn.classList.add('border-[#7A003C]');
        }
    }

    function syncDetailLinks() {
        const buyLink = document.getElementById('detail-buy-link');
        const addressLink = document.getElementById('detail-address-link');
        const query = '?qty=' + detailSelectedQty
            + (detailSelectedSize ? '&size=' + encodeURIComponent(detailSelectedSize) : '')
            + (detailSelectedColor ? '&color=' + encodeURIComponent(detailSelectedColor) : '');
        if (buyLink) buyLink.setAttribute('href', buyLink.getAttribute('data-base-href') + query);
        if (addressLink) addressLink.setAttribute('href', addressLink.getAttribute('data-base-href') + query);
    }

    function selectProductColor(color, btn) {
        detailSelectedColor = color;
        const colorLabel = document.getElementById('detail-color-label');
        const colorInput = document.getElementById('detail-cart-color');
        if (colorLabel) colorLabel.textContent = color;
        if (colorInput) colorInput.value = color;

        document.querySelectorAll('.product-color-pill').forEach(function (el) {
            el.classList.remove('border-[#7A003C]', 'bg-[#7A003C]', 'text-white');
            el.classList.add('border-gray-300', 'bg-white', 'text-slate-800');
        });
        if (btn) {
            btn.classList.remove('border-gray-300', 'bg-white', 'text-slate-800');
            btn.classList.add('border-[#7A003C]', 'bg-[#7A003C]', 'text-white');
        }
        syncDetailLinks();
    }

    function selectProductSize(size, btn) {
        detailSelectedSize = size;
        const sizeLabel = document.getElementById('detail-size-label');
        const sizeInput = document.getElementById('detail-cart-size');
        if (sizeLabel) sizeLabel.textContent = size;
        if (sizeInput) sizeInput.value = size;

        document.querySelectorAll('.product-size-pill').forEach(function (el) {
            el.classList.remove('border-[#7A003C]', 'bg-[#7A003C]', 'text-white');
            el.classList.add('border-gray-300', 'bg-white', 'text-[#7A003C]');
        });
        if (btn) {
            btn.classList.remove('border-gray-300', 'bg-white', 'text-[#7A003C]');
            btn.classList.add('border-[#7A003C]', 'bg-[#7A003C]', 'text-white');
        }
        syncDetailLinks();
    }

    function updateDetailQty(delta) {
        const disp = document.getElementById('detail-qty-display');
        const cartInput = document.getElementById('detail-cart-qty');
        const priceEl = document.getElementById('detail-price-display');
        const oldPriceEl = document.getElementById('detail-old-price-display');

        let qty = parseInt(disp.textContent || '1', 10) + delta;
        if (qty < 1) qty = 1;
        if (qty > 99) qty = 99;
        detailSelectedQty = qty;

        disp.textContent = qty;
        if (cartInput) cartInput.value = qty;
        syncDetailLinks();

        if (priceEl && detailUnitPrice > 0) {
            priceEl.textContent = '₹' + Math.round(detailUnitPrice * qty).toLocaleString('en-IN');
        }
        if (oldPriceEl && detailOldPrice > 0) {
            oldPriceEl.textContent = '₹' + Math.round(detailOldPrice * qty).toLocaleString('en-IN');
        }
    }
</script>
@endpush
