@extends('layouts.app')

@section('content')
<div class="max-w-6xl mx-auto px-3 sm:px-6 lg:px-8 py-8">
    <h1 class="text-2xl font-extrabold text-[#7A003C] mb-6">
        <i class="fa-solid fa-cart-shopping mr-2 text-pink-600"></i>My Shopping Cart
    </h1>

    @if($items->isEmpty())
        <div class="bg-white rounded-2xl border border-gray-200 p-10 text-center space-y-3 shadow-sm">
            <p class="text-slate-600 font-semibold">Your VardanShop cart is empty.</p>
            <a href="{{ route('home') }}" class="inline-block px-6 py-2.5 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white text-sm font-bold transition">
                Start Shopping
            </a>
        </div>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            {{-- Cart Items --}}
            <div class="lg:col-span-8 space-y-3">
                @foreach($items as $item)
                    @php $p = $item->product; @endphp
                    @if($p)
                        <div class="bg-white rounded-2xl border border-gray-200 p-4 flex flex-col sm:flex-row gap-4 items-start sm:items-center shadow-sm">
                            <a href="{{ route('products.show', $p) }}" class="w-24 h-24 rounded-xl overflow-hidden bg-gray-50 border border-gray-200 shrink-0">
                                <img src="{{ $p->imageUrl() }}" alt="{{ $p->title }}" class="w-full h-full object-cover">
                            </a>

                            <div class="flex-1 min-w-0">
                                <span class="text-[11px] font-bold text-pink-600 uppercase">{{ $p->displayCompanyName() }}</span>
                                <h2 class="font-bold text-slate-900 text-sm sm:text-base truncate">
                                    <a href="{{ route('products.show', $p) }}" class="hover:text-pink-600">{{ $p->title }}</a>
                                </h2>
                                <div class="flex flex-wrap gap-1.5 mt-1">
                                    @if($item->selected_size)
                                        <span class="inline-block px-2 py-0.5 rounded bg-pink-50 text-[#7A003C] border border-pink-200 text-[11px] font-bold uppercase">
                                            Size: {{ $item->selected_size }}
                                        </span>
                                    @endif
                                    @if($item->selected_color)
                                        <span class="inline-block px-2 py-0.5 rounded bg-gray-100 text-slate-800 border border-gray-200 text-[11px] font-bold">
                                            Color: {{ $item->selected_color }}
                                        </span>
                                    @endif
                                </div>
                                <div class="flex items-baseline gap-2 mt-1">
                                    <span class="text-base font-extrabold text-[#7A003C]">&#8377;{{ number_format((float) $p->price * $item->quantity, 0) }}</span>
                                    @if($p->old_price && $p->old_price > $p->price)
                                        <span class="text-xs text-slate-400 line-through">&#8377;{{ number_format((float) $p->old_price * $item->quantity, 0) }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-3 w-full sm:w-auto justify-between sm:justify-end">
                                <form action="{{ route('cart.update', $item) }}" method="POST" class="flex items-center gap-1.5">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" name="quantity" value="{{ max(1, $item->quantity - 1) }}" class="w-7 h-7 rounded-lg border border-gray-300 font-bold text-[#7A003C] hover:bg-pink-500 hover:text-white">-</button>
                                    <span class="w-7 text-center text-sm font-bold">{{ $item->quantity }}</span>
                                    <button type="submit" name="quantity" value="{{ $item->quantity + 1 }}" class="w-7 h-7 rounded-lg border border-gray-300 font-bold text-[#7A003C] hover:bg-pink-500 hover:text-white">+</button>
                                </form>

                                <a href="{{ route('buy.show', $p) }}?qty={{ $item->quantity }}{{ $item->selected_size ? '&size=' . urlencode($item->selected_size) : '' }}{{ $item->selected_color ? '&color=' . urlencode($item->selected_color) : '' }}" class="px-3.5 py-2 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white text-xs font-bold transition">
                                    Buy Now
                                </a>

                                <form action="{{ route('cart.remove', $item) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-bold text-rose-600 hover:underline px-1" title="Remove">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>

            {{-- Cart Summary --}}
            <div class="lg:col-span-4 bg-white rounded-2xl border border-gray-200 p-5 shadow-sm h-fit space-y-4">
                <h2 class="font-extrabold text-[#7A003C] border-b border-gray-100 pb-3">Price Details</h2>
                <div class="space-y-2.5 text-sm">
                    <div class="flex justify-between">
                        <span class="text-slate-600">Total MRP</span>
                        <span class="font-semibold">&#8377;{{ number_format($mrpTotal, 2) }}</span>
                    </div>
                    <div class="flex justify-between text-emerald-700">
                        <span>Total Discount</span>
                        <span class="font-bold">- &#8377;{{ number_format($discountTotal, 2) }}</span>
                    </div>
                    <div class="flex justify-between text-base font-extrabold text-[#7A003C] pt-3 border-t border-gray-200">
                        <span>Order Total</span>
                        <span>&#8377;{{ number_format($sellingTotal, 2) }}</span>
                    </div>
                </div>
                <p class="text-xs text-emerald-700 font-semibold">You save &#8377;{{ number_format($discountTotal, 0) }} on this order!</p>

                @php $totalQtyCount = (int) $items->sum('quantity'); @endphp
                <a href="{{ route('cart.checkout') }}"
                   class="block w-full text-center py-3.5 px-4 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-extrabold text-sm shadow transition">
                    <i class="fa-solid fa-bag-shopping mr-1.5"></i>
                    Place Order </a>
                <p class="text-[11px] text-center text-slate-500">Buy all cart items together with one secure Razorpay payment.</p>
            </div>
        </div>
    @endif
</div>
@endsection
