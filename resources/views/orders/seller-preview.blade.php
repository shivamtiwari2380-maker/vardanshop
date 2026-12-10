@extends('layouts.app')

@section('content')
@php
    $p = $order->product;
    $seller = $p?->user;
    $gst = $order->gstBreakdown();
    $sellerAddress = $p?->exact_address ?: trim(($seller?->address ?? '') . ', ' . ($seller?->city ?? '') . ($seller?->pincode ? ' - ' . $seller->pincode : ''), ', ');
@endphp
<div class="max-w-4xl mx-auto px-3 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('seller.dashboard', ['tab' => 'orders-received']) }}" class="text-xs font-bold text-pink-600 hover:underline">&larr; Back to Seller Orders</a>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#7A003C] mt-1">Seller Order Preview &amp; Status Control</h1>
            <p class="text-xs text-slate-600">Review buyer &amp; product details below, then Confirm, Dispatch, or Mark Delivered.</p>
        </div>
        <span class="px-3.5 py-1.5 rounded-full text-xs font-extrabold uppercase {{ $order->isDelivered() ? 'bg-emerald-100 text-emerald-800' : ($order->order_status === 'cancelled' ? 'bg-rose-100 text-rose-700' : 'bg-pink-100 text-[#7A003C]') }}">
            {{ $order->statusLabel() }}
        </span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {{-- Order & Product Preview --}}
        <div class="lg:col-span-7 bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-4">
            <div class="flex items-start gap-4 border-b border-gray-100 pb-4">
                <img src="{{ $p?->imageUrl() }}" alt="{{ $p?->title }}" class="w-20 h-20 rounded-xl object-cover border border-gray-200 shrink-0">
                <div class="min-w-0 flex-1 text-xs space-y-1">
                    <span class="text-pink-600 font-bold uppercase block">{{ $order->order_number }}</span>
                    <h2 class="text-base font-extrabold text-slate-900">{{ $p?->title }}</h2>
                    <p class="text-slate-600">
                        Order Date: <strong>{{ $order->created_at?->format('d M Y, h:i A') }}</strong>
                    </p>
                    <div class="flex flex-wrap gap-2 pt-1">
                        <span class="px-2 py-0.5 rounded bg-gray-100 font-bold text-slate-800">Qty: {{ $order->quantity }}</span>
                        @if($order->selected_size)
                            <span class="px-2 py-0.5 rounded bg-pink-50 border border-pink-200 font-bold text-[#7A003C] uppercase">Size: {{ $order->selected_size }}</span>
                        @endif
                        @if($order->selected_color || $p?->color)
                            <span class="px-2 py-0.5 rounded bg-pink-50 border border-pink-200 font-bold text-[#7A003C]">Color: {{ $order->selected_color ?: $p?->color }}</span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Clothes & Product Specifications Uploaded by Seller --}}
            @php
                $pSizes = is_array($p?->sizes) ? array_values(array_filter($p->sizes)) : [];
                $hasClothesSpecs = !empty($pSizes) || $order->selected_color || $p?->color || $p?->material || $p?->sleeve_pattern || $p?->fit_shape || $p?->highlights;
            @endphp
            @if($hasClothesSpecs)
                <div class="p-4 rounded-xl bg-pink-50/40 border border-pink-200 text-xs space-y-2.5">
                    <h3 class="font-extrabold text-[#7A003C] uppercase">Clothes &amp; Product Details</h3>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                        @if($order->selected_size || !empty($pSizes))
                            <div class="p-2 rounded-lg bg-white border border-gray-200">
                                <span class="text-slate-500 block text-[10px]">{{ $order->selected_size ? 'Ordered Size' : 'Available Sizes' }}</span>
                                <strong class="text-[#7A003C] uppercase">{{ $order->selected_size ?: implode(', ', $pSizes) }}</strong>
                            </div>
                        @endif
                        @if($order->selected_color || $p?->color)
                            <div class="p-2 rounded-lg bg-white border border-gray-200">
                                <span class="text-slate-500 block text-[10px]">{{ $order->selected_color ? 'Ordered Color' : 'Available Colors' }}</span>
                                <strong class="text-[#7A003C]">{{ $order->selected_color ?: $p?->color }}</strong>
                            </div>
                        @endif
                        @if($p?->material)
                            <div class="p-2 rounded-lg bg-white border border-gray-200">
                                <span class="text-slate-500 block text-[10px]">Fabric / Material</span>
                                <strong class="text-slate-900">{{ $p->material }}</strong>
                            </div>
                        @endif
                        @if($p?->sleeve_pattern)
                            <div class="p-2 rounded-lg bg-white border border-gray-200">
                                <span class="text-slate-500 block text-[10px]">Sleeve / Pattern</span>
                                <strong class="text-slate-900">{{ $p->sleeve_pattern }}</strong>
                            </div>
                        @endif
                        @if($p?->fit_shape)
                            <div class="p-2 rounded-lg bg-white border border-gray-200">
                                <span class="text-slate-500 block text-[10px]">Fit / Shape</span>
                                <strong class="text-slate-900">{{ $p->fit_shape }}</strong>
                            </div>
                        @endif
                        @if($p)
                            <div class="p-2 rounded-lg bg-white border border-gray-200">
                                <span class="text-slate-500 block text-[10px]">Return Policy</span>
                                <strong class="text-slate-900">{{ $p->returnPolicyLabel() }}</strong>
                            </div>
                        @endif
                    </div>
                    @if($p?->highlights)
                        <div class="pt-1 text-slate-700">
                            <span class="font-bold text-[#7A003C] block">Highlights:</span>
                            <p class="whitespace-pre-line">{{ $p->highlights }}</p>
                        </div>
                    @endif
                </div>
            @endif

            {{-- Price & GST Summary --}}
            <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 text-xs space-y-2">
                <h3 class="font-extrabold text-[#7A003C] uppercase">Price &amp; GST Details</h3>
                <div class="flex justify-between">
                    <span class="text-slate-600">Taxable Value</span>
                    <span class="font-semibold">&#8377;{{ number_format($gst['taxable'], 2) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-600">GST ({{ $gst['rate'] }}% Included: CGST + SGST)</span>
                    <span class="font-semibold">&#8377;{{ number_format($gst['total_gst'], 2) }}</span>
                </div>
                <div class="flex justify-between font-extrabold text-sm text-[#7A003C] pt-2 border-t border-gray-200">
                    <span>Order Total</span>
                    <span>&#8377;{{ number_format((float) $order->total_amount, 2) }}</span>
                </div>
                <div class="flex justify-between pt-1">
                    <span class="text-slate-600">Payment Method / Status</span>
                    <strong class="uppercase">{{ $order->payment_method }} ({{ $order->payment_status }})</strong>
                </div>
            </div>

            {{-- Buyer Delivery & Seller Return Address --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div class="p-3.5 rounded-xl border border-gray-200 space-y-1">
                    <span class="font-extrabold text-[#7A003C] uppercase block">Deliver To ({{ strtoupper($order->address_type ?? 'HOME') }})</span>
                    <strong class="text-slate-900 block">{{ $order->buyer_name }}</strong>
                    <span class="text-slate-600 block">Phone: {{ $order->buyer_phone }}</span>
                    @if($order->buyer_email)<span class="text-slate-500 block">{{ $order->buyer_email }}</span>@endif
                    <p class="text-slate-700 pt-1">{{ $order->shipping_address }}, {{ $order->city }}</p>
                </div>
                <div class="p-3.5 rounded-xl border border-gray-200 bg-pink-50/40 space-y-1">
                    <span class="font-extrabold text-[#7A003C] uppercase block">Ship From / Return Address</span>
                    <strong class="text-slate-900 block">{{ $p?->displayCompanyName() }}</strong>
                    @if($seller?->gst_number)<span class="text-slate-700 block">GSTIN: {{ $seller->gst_number }}</span>@endif
                    <p class="text-slate-700 pt-1">{{ $sellerAddress ?: 'Verified Seller Warehouse, India' }}</p>
                </div>
            </div>
        </div>

        {{-- Seller Status Actions --}}
        <div class="lg:col-span-5 bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-4 h-fit">
            <h2 class="text-base font-extrabold text-[#7A003C] border-b border-gray-100 pb-2">Update Order Status (Seller)</h2>
            <p class="text-xs text-slate-600">
                User ko final Tax Invoice / QR Receipt tabhi milega jab aap status ko <strong>Delivered</strong> mark karenge.
            </p>

            @if($order->order_status === 'cancelled')
                <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold">
                    This order is Cancelled.
                </div>
            @else
                <div class="space-y-2.5">
                    @foreach([
                        'confirmed' => ['Confirm Order', 'bg-[#7A003C] hover:bg-pink-500 text-white'],
                        'dispatched' => ['Mark Shipped / Out for Delivery', 'bg-pink-600 hover:bg-pink-700 text-white'],
                        'delivered' => ['Mark Order Delivered (Unlock Receipt)', 'bg-emerald-600 hover:bg-emerald-700 text-white'],
                    ] as $stKey => [$btnLabel, $btnClass])
                        <form action="{{ route('seller.orders.status', $order->order_number) }}" method="POST">
                            @csrf
                            <input type="hidden" name="order_status" value="{{ $stKey }}">
                            <button type="submit"
                                    class="w-full py-2.5 px-4 rounded-xl text-xs font-extrabold transition shadow-sm {{ $btnClass }} {{ $order->order_status === $stKey ? 'ring-2 ring-offset-1 ring-pink-400' : '' }}">
                                {{ $btnLabel }} @if($order->order_status === $stKey) (Current) @endif
                            </button>
                        </form>
                    @endforeach
                </div>

                <form action="{{ route('seller.orders.status', $order->order_number) }}" method="POST" class="pt-3 border-t border-gray-100 flex items-center gap-2 text-xs">
                    @csrf
                    <select name="order_status" class="flex-1 px-3 py-2 rounded-xl border border-gray-300 font-bold text-[#7A003C]">
                        <option value="pending" @selected($order->order_status === 'pending')>Order Placed</option>
                        <option value="confirmed" @selected($order->order_status === 'confirmed')>Confirmed</option>
                        <option value="dispatched" @selected($order->order_status === 'dispatched')>Shipped / Dispatched</option>
                        <option value="delivered" @selected($order->isDelivered())>Delivered</option>
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold">Update</button>
                </form>

                @if(!$order->isDelivered())
                    <form action="{{ route('orders.cancel', $order->order_number) }}" method="POST" onsubmit="return confirm('Cancel this order?')" class="pt-2">
                        @csrf
                        <button type="submit" class="w-full py-2 rounded-xl border border-rose-300 text-rose-600 hover:bg-rose-50 text-xs font-bold">
                            Cancel Order
                        </button>
                    </form>
                @else
                    <a href="{{ route('orders.receipt', $order->order_number) }}" class="block w-full text-center py-2.5 rounded-xl bg-pink-50 border border-pink-300 text-[#7A003C] text-xs font-extrabold hover:bg-pink-100">
                        View Delivered Tax Invoice &amp; QR Receipt &rarr;
                    </a>
                @endif
            @endif
        </div>
    </div>
</div>
@endsection
