@extends('layouts.app')

@section('content')
@php
    $defaultAddrType = old('address_type', $user?->address_type ?: 'home');
    $totalQtyCount = (int) $items->sum('quantity');
@endphp
<div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-6 sm:py-8">
    <div class="flex items-center justify-center gap-2 sm:gap-4 text-xs font-bold mb-6 flex-wrap">
        <span id="cart-step-pill-1" class="px-3 py-1.5 rounded-full bg-[#7A003C] text-white">1. Delivery Address</span>
        <span class="text-slate-400">&rarr;</span>
        <span id="cart-step-pill-2" class="px-3 py-1.5 rounded-full bg-gray-200 text-slate-600">2. Combined Order Summary</span>
        <span class="text-slate-400">&rarr;</span>
        <span class="px-3 py-1.5 rounded-full bg-gray-200 text-slate-600">3. Place Order</span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- LEFT: All Cart Items Combined Summary --}}
        <div class="lg:col-span-5 space-y-4">
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm space-y-3">
                <div class="flex items-center justify-between border-b border-gray-100 pb-2.5">
                    <h2 class="font-extrabold text-[#7A003C] text-base">
                        <i class="fa-solid fa-cart-shopping text-pink-600 mr-1.5"></i>Cart Items ({{ $totalQtyCount }})
                    </h2>
                    <a href="{{ route('cart.index') }}" class="text-xs font-bold text-pink-600 hover:underline">Edit Cart</a>
                </div>

                <div class="space-y-3 max-h-96 overflow-y-auto pr-1">
                    @foreach($items as $item)
                        @php $p = $item->product; @endphp
                        <div class="flex items-center gap-3 p-2.5 rounded-xl bg-gray-50 border border-gray-100">
                            <img src="{{ $p->imageUrl() }}" alt="{{ $p->title }}" class="w-14 h-14 rounded-lg object-cover border border-gray-200 shrink-0">
                            <div class="flex-1 min-w-0">
                                <span class="text-[10px] font-bold text-pink-600 uppercase block truncate">{{ $p->displayCompanyName() }}</span>
                                <h3 class="text-xs font-bold text-slate-900 truncate">{{ $p->title }}</h3>
                                <div class="flex flex-wrap items-center gap-2 mt-0.5 text-[11px] text-slate-600">
                                    <span>Qty: <strong>{{ $item->quantity }}</strong></span>
                                    @if($item->selected_size)
                                        <span class="px-1.5 py-0.5 rounded bg-pink-100 text-[#7A003C] font-bold uppercase text-[10px]">Size: {{ $item->selected_size }}</span>
                                    @endif
                                    @if($item->selected_color)
                                        <span class="px-1.5 py-0.5 rounded bg-gray-100 text-slate-800 border border-gray-200 font-bold text-[10px]">Color: {{ $item->selected_color }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="text-xs sm:text-sm font-extrabold text-[#7A003C] block">&#8377;{{ number_format((float) $p->price * $item->quantity, 0) }}</span>
                                @if($p->old_price && $p->old_price > $p->price)
                                    <span class="text-[10px] text-slate-400 line-through">&#8377;{{ number_format((float) $p->old_price * $item->quantity, 0) }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="pt-3 border-t border-gray-200 space-y-2 text-xs sm:text-sm">
                    <div class="flex justify-between">
                        <span class="text-slate-600">Total MRP ({{ $totalQtyCount }} items)</span>
                        <span class="font-semibold">&#8377;{{ number_format($mrpTotal, 2) }}</span>
                    </div>
                    <div class="flex justify-between text-emerald-700">
                        <span>Total Discount</span>
                        <span class="font-bold">- &#8377;{{ number_format($discountTotal, 2) }}</span>
                    </div>
                    <div class="flex justify-between text-base font-extrabold text-[#7A003C] pt-2 border-t border-gray-100">
                        <span>Combined Order Total</span>
                        <span>&#8377;{{ number_format($sellingTotal, 2) }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- RIGHT: Delivery Address + Payment --}}
        <div class="lg:col-span-7 bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-sm">
            <form id="cart-checkout-form" action="{{ route('cart.placeOrder') }}" method="POST" class="space-y-5">
                @csrf
                <div id="cart-checkout-error-box" class="hidden rounded-xl bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 text-xs font-semibold"></div>

                {{-- STEP 1: DELIVERY ADDRESS --}}
                <div id="cart-step-1-address" class="space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                        <h1 class="text-lg font-extrabold text-[#7A003C]">1. Delivery Address</h1>
                        <div class="flex items-center gap-3">
                            <button type="button" id="cart-fetch-gps-btn" onclick="fetchCartGpsLocation()"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-pink-50 border border-pink-300 text-[#7A003C] hover:bg-pink-500 hover:text-white text-xs font-bold transition">
                                <i class="fa-solid fa-location-crosshairs"></i> Use Current Location
                            </button>
                            @if($user?->address)
                                <button type="button" onclick="clearCartAddressFields()" class="text-xs font-bold text-pink-600 hover:underline">
                                    + New Address
                                </button>
                            @endif
                        </div>
                    </div>

                    <p id="cart-gps-status" class="hidden text-xs font-semibold text-pink-700 bg-pink-50 border border-pink-200 rounded-xl px-3 py-2"></p>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Address Type *</label>
                        <div class="flex flex-wrap gap-2.5">
                            @foreach(['home' => 'Home', 'work' => 'Work', 'office' => 'Office'] as $typeKey => $typeLabel)
                                <label class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-300 bg-gray-50 text-xs font-bold text-[#7A003C] cursor-pointer">
                                    <input type="radio" name="address_type" value="{{ $typeKey }}" @checked($defaultAddrType === $typeKey)>
                                    <span>{{ $typeLabel }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Full Name *</label>
                            <input type="text" id="cart_addr_name" name="buyer_name" value="{{ old('buyer_name', $user?->name) }}" required class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Contact Number *</label>
                            <input type="text" id="cart_addr_phone" name="buyer_phone" value="{{ old('buyer_phone', $user?->phone) }}" required class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">House No. / Building Name *</label>
                            <input type="text" id="cart_addr_house" name="house_no" value="{{ old('house_no', $user?->address) }}" required placeholder="e.g. House 24, Shanti Niwas" class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Road Name / Area / Colony *</label>
                            <input type="text" id="cart_addr_road" name="road_area" value="{{ old('road_area', $user?->city) }}" required placeholder="e.g. MG Road, Civil Lines" class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Pincode *</label>
                            <input type="text" id="cart_addr_pincode" name="pincode" value="{{ old('pincode', $user?->pincode) }}" required class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Subdistrict / Block *</label>
                            <input type="text" id="cart_addr_subdistrict" name="subdistrict" value="{{ old('subdistrict', $user?->subdistrict ?: $user?->city) }}" required class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">District *</label>
                            <input type="text" id="cart_addr_district" name="district" value="{{ old('district', $user?->district ?: $user?->city) }}" required class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Email *</label>
                        <input type="email" name="buyer_email" value="{{ old('buyer_email', $user?->email) }}" required class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                    </div>

                    <button type="button" onclick="showCartOrderSummary()" class="w-full py-3 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-extrabold text-sm transition">
                        Continue to Order Summary &rarr;
                    </button>
                </div>

                {{-- STEP 2: ORDER SUMMARY & PAYMENT --}}
                <div id="cart-step-2-summary" class="hidden space-y-4">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                        <h2 class="text-lg font-extrabold text-[#7A003C]">2. Combined Order Summary</h2>
                        <button type="button" onclick="backToCartAddress()" class="text-xs font-bold text-pink-600 hover:underline">Change Address</button>
                    </div>

                    <div class="p-3.5 rounded-xl bg-gray-50 border border-gray-200 text-xs space-y-1">
                        <span class="font-bold text-slate-500 uppercase text-[10px]">Deliver All {{ $totalQtyCount }} Item(s) To:</span>
                        <p id="cart-summary-address-text" class="font-semibold text-slate-900"></p>
                    </div>

                    <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 space-y-2 text-sm">
                        <div class="flex justify-between">
                            <span class="text-slate-600">Total Payable ({{ $totalQtyCount }} items)</span>
                            <span class="text-base font-extrabold text-[#7A003C]">&#8377;{{ number_format($sellingTotal, 2) }}</span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Payment Method *</label>
                        <input type="hidden" id="cart_payment_method" name="payment_method" value="online">
                        <div class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-pink-200 bg-pink-50/60 font-bold text-[#7A003C] flex items-center justify-between">
                            <span><i class="fa-solid fa-shield-halved mr-1.5 text-emerald-600"></i>Pay Online via Razorpay (UPI / Card / NetBanking)</span>
                            <span class="text-[11px] font-extrabold text-emerald-700">100% Secure</span>
                        </div>
                    </div>

                    <button id="cart-submit-btn" type="submit" class="w-full py-3.5 px-6 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-extrabold text-sm shadow transition">
                        Place Order (&#8377;{{ number_format($sellingTotal, 2) }})
                    </button>
                </div>
            </form>

            {{-- Hidden Razorpay Verification Forms --}}
            <form id="cart-rzp-verify-form" action="{{ route('payment.verify') }}" method="POST" class="hidden">
                @csrf
                <input type="hidden" name="payment_id" id="cart_rzp_verify_payment_id">
                <input type="hidden" name="razorpay_order_id" id="cart_rzp_verify_order_id">
                <input type="hidden" name="razorpay_payment_id" id="cart_rzp_verify_rzp_payment_id">
                <input type="hidden" name="razorpay_signature" id="cart_rzp_verify_signature">
            </form>
            <form id="cart-rzp-pending-form" action="{{ route('payment.markPending') }}" method="POST" class="hidden">
                @csrf
                <input type="hidden" name="payment_id" id="cart_rzp_pending_payment_id">
            </form>
            <form id="cart-rzp-failed-form" action="{{ route('payment.markFailed') }}" method="POST" class="hidden">
                @csrf
                <input type="hidden" name="payment_id" id="cart_rzp_failed_payment_id">
                <input type="hidden" name="razorpay_payment_id" id="cart_rzp_failed_rzp_payment_id">
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
function clearCartAddressFields() {
    ['cart_addr_house', 'cart_addr_road', 'cart_addr_pincode', 'cart_addr_subdistrict', 'cart_addr_district'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
}

function fetchCartGpsLocation() {
    const msg = document.getElementById('cart-gps-status');
    if (!navigator.geolocation) { alert('Geolocation not supported.'); return; }
    if (msg) { msg.textContent = 'Detecting current location...'; msg.classList.remove('hidden'); }
    navigator.geolocation.getCurrentPosition(async function (pos) {
        try {
            const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${pos.coords.latitude}&lon=${pos.coords.longitude}`, { headers: { 'Accept': 'application/json' } });
            const d = await res.json();
            const a = d.address || {};
            const road = [a.road, a.neighbourhood, a.suburb, a.village].filter(Boolean).join(', ');
            if (road) document.getElementById('cart_addr_road').value = road.substring(0, 180);
            if (a.postcode) document.getElementById('cart_addr_pincode').value = a.postcode;
            if (a.county || a.town || a.city) document.getElementById('cart_addr_subdistrict').value = a.county || a.town || a.city;
            if (a.city || a.state_district) document.getElementById('cart_addr_district').value = a.city || a.state_district;
            if (msg) msg.textContent = 'Location fetched! Enter House No. / Building Name.';
        } catch (e) {
            if (msg) msg.textContent = 'Could not look up address automatically.';
        }
    }, function () {
        if (msg) msg.textContent = 'Location permission denied. Enter address manually.';
    });
}

function showCartOrderSummary() {
    const name = document.getElementById('cart_addr_name').value.trim();
    const phone = document.getElementById('cart_addr_phone').value.trim();
    const house = document.getElementById('cart_addr_house').value.trim();
    const road = document.getElementById('cart_addr_road').value.trim();
    const pin = document.getElementById('cart_addr_pincode').value.trim();
    const sub = document.getElementById('cart_addr_subdistrict').value.trim();
    const dist = document.getElementById('cart_addr_district').value.trim();

    if (!name || !phone || !house || !road || !pin || !sub || !dist) {
        alert('Please fill all delivery address fields before continuing.');
        return;
    }

    const addrType = document.querySelector('input[name="address_type"]:checked')?.value || 'home';
    document.getElementById('cart-summary-address-text').textContent =
        `[${addrType.toUpperCase()}] ${name} (${phone}) — ${house}, ${road}, ${sub}, ${dist} - ${pin}`;

    document.getElementById('cart-step-1-address').classList.add('hidden');
    document.getElementById('cart-step-2-summary').classList.remove('hidden');
    document.getElementById('cart-step-pill-2').classList.replace('bg-gray-200', 'bg-[#7A003C]');
    document.getElementById('cart-step-pill-2').classList.replace('text-slate-600', 'text-white');
}

function backToCartAddress() {
    document.getElementById('cart-step-2-summary').classList.add('hidden');
    document.getElementById('cart-step-1-address').classList.remove('hidden');
}

(function () {
    const form = document.getElementById('cart-checkout-form');
    if (!form) return;

    const methodSelect = document.getElementById('cart_payment_method');
    const submitBtn = document.getElementById('cart-submit-btn');
    const errorBox = document.getElementById('cart-checkout-error-box');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    function showErr(msg) {
        if (!errorBox) return;
        errorBox.textContent = msg;
        errorBox.classList.remove('hidden');
    }

    form.addEventListener('submit', async function (e) {
        if (!methodSelect || methodSelect.value !== 'online') {
            return;
        }
        e.preventDefault();
        errorBox?.classList.add('hidden');

        if (typeof Razorpay === 'undefined') {
            showErr('Razorpay Checkout script failed to load. Please retry.');
            return;
        }

        const origText = submitBtn.textContent;
        submitBtn.disabled = true;
        submitBtn.textContent = 'Opening Razorpay Payment...';

        try {
            const res = await fetch(@json(route('payment.createCartOrder')), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new FormData(form)
            });

            const payload = await res.json();
            if (!res.ok) {
                const firstErr = payload?.errors ? Object.values(payload.errors)[0][0] : null;
                showErr(firstErr || payload?.message || 'Unable to start Razorpay checkout.');
                submitBtn.disabled = false;
                submitBtn.textContent = origText;
                return;
            }

            let paymentHandled = false;
            const rzp = new Razorpay({
                key: payload.razorpay_key,
                amount: payload.amount,
                currency: payload.currency,
                name: payload.name,
                description: payload.description,
                order_id: payload.razorpay_order_id,
                prefill: payload.prefill,
                theme: { color: '#7A003C' },
                handler: function (response) {
                    paymentHandled = true;
                    document.getElementById('cart_rzp_verify_payment_id').value = payload.payment_id;
                    document.getElementById('cart_rzp_verify_order_id').value = response.razorpay_order_id;
                    document.getElementById('cart_rzp_verify_rzp_payment_id').value = response.razorpay_payment_id;
                    document.getElementById('cart_rzp_verify_signature').value = response.razorpay_signature;
                    document.getElementById('cart-rzp-verify-form').submit();
                },
                modal: {
                    ondismiss: function () {
                        if (paymentHandled) return;
                        document.getElementById('cart_rzp_pending_payment_id').value = payload.payment_id;
                        document.getElementById('cart-rzp-pending-form').submit();
                    }
                }
            });

            rzp.on('payment.failed', function (response) {
                paymentHandled = true;
                document.getElementById('cart_rzp_failed_payment_id').value = payload.payment_id;
                document.getElementById('cart_rzp_failed_rzp_payment_id').value = response?.error?.metadata?.payment_id || '';
                document.getElementById('cart-rzp-failed-form').submit();
            });
            rzp.open();
        } catch (err) {
            showErr('Network error while connecting to Razorpay.');
            submitBtn.disabled = false;
            submitBtn.textContent = origText;
        }
    });
})();
</script>
@endpush
