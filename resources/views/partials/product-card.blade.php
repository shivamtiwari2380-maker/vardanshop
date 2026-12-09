@php
    $isWishlisted = in_array($product->id, $wishlistIds ?? [], true);
    $unitPrice = (float) ($product->price ?? 0);
    $oldPrice = (float) ($product->old_price ?? 0);
    $discount = $product->discountPercent();
    $inStock = $product->inStock();
@endphp
<article class="vs-product-card bg-white rounded-xl sm:rounded-2xl border border-gray-200 shadow-sm hover:shadow-md transition overflow-hidden flex flex-col">
    {{-- Product Image + Wishlist Heart --}}
    <div class="relative aspect-[4/3] bg-gray-50 overflow-hidden group">
        <a href="{{ route('products.show', $product) }}" class="block w-full h-full">
            <img src="{{ $product->imageUrl() }}" alt="{{ $product->title }}" class="w-full h-full object-cover group-hover:scale-105 transition duration-300" loading="lazy">
        </a>

        @if(!$inStock)
            <span class="absolute top-2 left-2 px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-600 text-white shadow">
                Out of Stock
            </span>
        @elseif($discount > 0)
            <span class="absolute top-2 left-2 px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-600 text-white shadow">
                {{ $discount }}% OFF
            </span>
        @endif

        <button type="button"
                onclick="toggleWishlist('{{ $product->slug }}', this)"
                title="Wishlist"
                class="absolute top-2 right-2 w-7 h-7 sm:w-8 sm:h-8 rounded-full border shadow-sm flex items-center justify-center transition {{ $isWishlisted ? 'text-rose-600 border-rose-300 bg-rose-50' : 'text-slate-500 border-gray-200 bg-white hover:text-rose-600' }}">
            <i class="{{ $isWishlisted ? 'fa-solid' : 'fa-regular' }} fa-heart text-xs sm:text-sm"></i>
        </button>
    </div>

    {{-- Card Body --}}
    <div class="p-2.5 sm:p-3.5 flex-1 flex flex-col">
        {{-- Company Name --}}
        <span class="text-[10px] sm:text-[11px] font-bold text-pink-600 uppercase tracking-wide truncate">
            {{ $product->displayCompanyName() }}
        </span>

        {{-- Title --}}
        <h3 class="font-bold text-slate-900 text-xs sm:text-sm leading-snug line-clamp-2 mt-0.5">
            <a href="{{ route('products.show', $product) }}" class="hover:text-pink-600 transition">{{ $product->title }}</a>
        </h3>

        {{-- Short Description --}}
        <p class="text-[11px] text-slate-500 line-clamp-1 mt-1">{{ $product->public_summary }}</p>

        {{-- Price + Strikethrough Old Price --}}
        <div class="flex flex-wrap items-baseline gap-1.5 mt-2">
            <span class="vs-price-display text-sm sm:text-base font-extrabold text-[#7A003C]">
                &#8377;{{ number_format($unitPrice, 0) }}
            </span>
            @if($oldPrice > $unitPrice)
                <span class="vs-old-price-display text-[11px] sm:text-xs text-slate-400 line-through">
                    &#8377;{{ number_format($oldPrice, 0) }}
                </span>
            @endif
        </div>

        {{-- Rating & Reviews (Controlled by Seller) --}}
        @if($product->show_reviews)
            <div class="flex items-center gap-1.5 mt-1.5">
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[10px] font-bold">
                    {{ number_format((float) $product->rating_avg, 1) }} <i class="fa-solid fa-star text-[8px]"></i>
                </span>
                <span class="text-[10px] text-slate-500">({{ $product->reviews_count > 0 ? $product->reviews_count : 'Verified' }})</span>
            </div>
        @endif

        {{-- Quantity (- 1 +) + Add to Cart & Buy Buttons --}}
        <div class="mt-auto pt-2.5 space-y-2">
            @if($inStock)
                <div class="flex items-center justify-between bg-gray-100 rounded-lg px-2 py-1 border border-gray-200">
                    <span class="text-[10px] font-semibold text-slate-600">Qty</span>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="changeCardQty(this, -1, {{ $unitPrice }}, {{ $oldPrice }})" class="w-5 h-5 rounded bg-white border border-gray-300 text-xs font-bold text-[#7A003C] hover:bg-pink-500 hover:text-white flex items-center justify-center">-</button>
                        <span class="vs-qty-value text-xs font-extrabold text-slate-900 min-w-[14px] text-center">1</span>
                        <button type="button" onclick="changeCardQty(this, 1, {{ $unitPrice }}, {{ $oldPrice }})" class="w-5 h-5 rounded bg-white border border-gray-300 text-xs font-bold text-[#7A003C] hover:bg-pink-500 hover:text-white flex items-center justify-center">+</button>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-1.5">
                    <form action="{{ route('cart.add', $product) }}" method="POST" onsubmit="addToCartFromCard(this, event)">
                        @csrf
                        <input type="hidden" name="quantity" value="1" class="vs-qty-input">
                        <button type="submit" class="w-full py-1.5 sm:py-2 px-2 rounded-lg text-[11px] font-bold border border-[#7A003C] text-[#7A003C] hover:bg-pink-500 hover:text-white hover:border-pink-500 transition flex items-center justify-center gap-1">
                            <i class="fa-solid fa-cart-plus"></i> Add Cart
                        </button>
                    </form>

                    <a href="{{ route('products.show', $product) }}?qty=1"
                       data-base-href="{{ route('products.show', $product) }}"
                       class="vs-buy-link w-full py-1.5 sm:py-2 px-2 rounded-lg text-[11px] font-bold bg-[#7A003C] hover:bg-pink-500 text-white transition flex items-center justify-center gap-1">
                        <i class="fa-solid fa-bolt"></i> Buy
                    </a>
                </div>
            @else
                <button type="button" disabled class="w-full py-2 rounded-lg text-[11px] font-bold bg-gray-200 text-gray-500 cursor-not-allowed">
                    Out of Stock
                </button>
            @endif
        </div>
    </div>
</article>
