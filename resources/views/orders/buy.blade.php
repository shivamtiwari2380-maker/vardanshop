@extends('layouts.app')

@section('content')
    @php
        $images = $product->allImageUrls();
        $unitPrice = (float) ($product->price ?? 0);
        $oldPrice =
            (float) ($product->old_price && $product->old_price > $unitPrice ? $product->old_price : $unitPrice);
        $discount = $product->discountPercent();
        $qty = $defaultQty ?? 1;
        $deliveryDays = (int) ($product->delivery_days ?? 4);
        $ownerName = $product->seller_contact_name ?: ($product->user?->name ?: $product->displayCompanyName());
        $availableSizes = is_array($product->sizes) ? array_values(array_filter($product->sizes)) : [];
        $activeSize = old('selected_size', $selectedSize ?? ($availableSizes[0] ?? ''));
        $availableColors = $product->availableColors();
        $activeColor = old('selected_color', $selectedColor ?? ($availableColors[0] ?? ''));
        $defaultAddrType = old('address_type', $user?->address_type ?: 'home');
    @endphp
    <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-6 sm:py-8">
        {{-- Progress Steps --}}
        <div class="flex items-center justify-center gap-2 sm:gap-4 text-xs font-bold mb-6">
            <span id="step-pill-1" class="px-3 py-1.5 rounded-full bg-[#7A003C] text-white">1. Product &amp; Delivery
                Address</span>
            <span class="text-slate-400">&rarr;</span>
            <span id="step-pill-2" class="px-3 py-1.5 rounded-full bg-gray-200 text-slate-600">2. Order Summary</span>
            <span class="text-slate-400">&rarr;</span>
            <span class="px-3 py-1.5 rounded-full bg-gray-200 text-slate-600">3. Payment</span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            {{-- LEFT: Clean Checkout Item Summary Card --}}
            <div class="lg:col-span-5 space-y-4">
                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm space-y-4 ">
                    <div class="relative aspect-[4/3] rounded-xl overflow-hidden bg-gray-50 border border-gray-100">
                        <img id="buy-main-img" src="{{ $images[0] }}" alt="{{ $product->title }}"
                            class="w-full h-full object-cover">
                        @if ($discount > 0)
                            <span
                                class="absolute top-3 left-3 px-2.5 py-1 rounded-lg bg-emerald-600 text-white text-xs font-bold">{{ $discount }}%
                                OFF</span>
                        @endif
                    </div>

                    <div class="space-y-2">
                        <span class="text-xs font-bold text-pink-600 uppercase">{{ $product->displayCompanyName() }}</span>
                        <h2 class="text-base sm:text-lg font-extrabold text-slate-900 leading-snug">
                            <a href="{{ route('products.show', $product) }}"
                                class="hover:text-pink-600">{{ $product->title }}</a>
                        </h2>

                        <div class="flex flex-wrap items-baseline gap-2.5">
                            <span
                                class="text-xl font-extrabold text-[#7A003C]">&#8377;{{ number_format($unitPrice, 0) }}</span>
                            @if ($oldPrice > $unitPrice)
                                <span
                                    class="text-sm text-slate-400 line-through">&#8377;{{ number_format($oldPrice, 0) }}</span>
                                <span
                                    class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-extrabold">{{ $discount }}%
                                    OFF</span>
                            @endif
                        </div>

                        <p class="text-xs text-slate-600">
                            Sold By: <strong>{{ $product->displayCompanyName() }}</strong> (Owner: {{ $ownerName }})
                        </p>
                        <p class="text-xs text-emerald-700 font-semibold">
                            <i class="fa-solid fa-truck-fast mr-1"></i>Expected delivery in {{ $deliveryDays }} days
                        </p>

                    </div>

                    {{-- Seller Product Specifications & Details Visible During Checkout --}}
                    @if (
                        $activeSize ||
                            $activeColor ||
                            $product->material ||
                            $product->color ||
                            $product->sleeve_pattern ||
                            $product->fit_shape ||
                            $product->highlights ||
                            $product->public_summary)
                        <div class="pt-3 border-t border-gray-100 space-y-2.5 text-xs">
                            @if ($activeSize || $activeColor || $product->material || $product->color || $product->sleeve_pattern || $product->fit_shape)
                                <div class="grid grid-cols-2 gap-2">
                                    @if ($activeSize)
                                        <div class="p-2 rounded-lg bg-pink-50 border border-pink-200">
                                            <span class="text-slate-500 block text-[10px]">Selected Size</span>
                                            <strong id="left-selected-size-text"
                                                class="text-[#7A003C] uppercase">{{ $activeSize }}</strong>
                                        </div>
                                    @endif
                                    @if ($activeColor || $product->color)
                                        <div class="p-2 rounded-lg bg-pink-50 border border-pink-200">
                                            <span class="text-slate-500 block text-[10px]">{{ $activeColor ? 'Selected Color' : 'Color' }}</span>
                                            <strong id="left-selected-color-text" class="text-[#7A003C]">{{ $activeColor ?: $product->color }}</strong>
                                        </div>
                                    @endif
                                    @if ($product->material)
                                        <div class="p-2 rounded-lg bg-gray-50">
                                            <span class="text-slate-500 block text-[10px]">Fabric / Material</span>
                                            <strong class="text-slate-900">{{ $product->material }}</strong>
                                        </div>
                                    @endif
                                    @if ($product->sleeve_pattern)
                                        <div class="p-2 rounded-lg bg-gray-50">
                                            <span class="text-slate-500 block text-[10px]">Sleeve / Pattern</span>
                                            <strong class="text-slate-900">{{ $product->sleeve_pattern }}</strong>
                                        </div>
                                    @endif
                                    @if ($product->fit_shape)
                                        <div class="p-2 rounded-lg bg-gray-50">
                                            <span class="text-slate-500 block text-[10px]">Fit / Shape</span>
                                            <strong class="text-slate-900">{{ $product->fit_shape }}</strong>
                                        </div>
                                    @endif
                                </div>
                            @endif

                            @if ($product->highlights)
                                <div>
                                    <span class="font-bold text-[#7A003C] block mb-1">Highlights:</span>
                                    <ul class="list-disc pl-4 text-slate-600 space-y-0.5">
                                        @foreach (preg_split('/\r\n|\r|\n/', trim($product->highlights)) as $line)
                                            @if (trim($line) !== '')
                                                <li>{{ trim($line) }}</li>
                                            @endif
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            @if ($product->public_summary)
                                <div>
                                    <span class="font-bold text-[#7A003C] block mb-0.5">Seller Description:</span>
                                    <p class="text-slate-600 leading-relaxed">
                                        {{ \Illuminate\Support\Str::limit($product->public_summary, 220) }}</p>
                                </div>
                            @endif
                        </div>
                    @endif

                    <div
                        class="grid grid-cols-3 gap-1.5 sm:gap-2 text-center pt-2 border-t border-gray-100 min-w-0 w-full">
                        <div class="min-w-0 break-words p-1.5 sm:p-2 rounded-lg bg-pink-50 border border-pink-200 text-[9px] sm:text-[10px] font-bold text-[#7A003C] leading-tight">
                            Verified Seller</div>
                        <div class="min-w-0 break-words p-1.5 sm:p-2 rounded-lg bg-pink-50 border border-pink-200 text-[9px] sm:text-[10px] font-bold text-[#7A003C] leading-tight">
                            Original Brand</div>
                        @if ($product->isReturnable())
                            <div
                                class="min-w-0 break-words p-1.5 sm:p-2 rounded-lg bg-emerald-50 border border-emerald-200 text-[9px] sm:text-[10px] font-bold text-emerald-700 leading-tight">
                                {{ $product->return_days }}-Day Easy Returns</div>
                        @else
                            <div
                                class="min-w-0 break-words p-1.5 sm:p-2 rounded-lg bg-rose-50 border border-rose-200 text-[9px] sm:text-[10px] font-bold text-rose-700 leading-tight">
                                Not Returnable</div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- RIGHT: Step 1 Delivery Address -> Step 2 Order Summary -> Continue -> Razorpay --}}
            <div class="lg:col-span-7 bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-sm">
                @if (!$product->inStock())
                    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm font-semibold">
                        This item is currently out of stock.
                    </div>
                @else
                    <form id="buy-checkout-form" action="{{ route('buy.store', $product) }}" method="POST"
                        class="space-y-5">
                        @csrf
                        <div id="checkout-error-box"
                            class="hidden rounded-xl bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 text-xs font-semibold">
                        </div>

                        {{-- STEP 1: DELIVERY ADDRESS --}}
                        <div id="step-1-address" class="space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                <h1 class="text-lg font-extrabold text-[#7A003C]">1. Delivery Address</h1>
                                <div class="flex items-center gap-3">
                                    <button type="button" id="fetch-gps-btn" onclick="fetchCurrentLocationAddress()"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-pink-50 border border-pink-300 text-[#7A003C] hover:bg-pink-500 hover:text-white text-xs font-bold transition">
                                        <i class="fa-solid fa-location-crosshairs"></i> Use Current Location
                                    </button>
                                    @if ($user?->address)
                                        <button type="button" onclick="toggleNewAddress()"
                                            class="text-xs font-bold text-pink-600 hover:underline">
                                            + Add New Address
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <p id="gps-status-msg"
                                class="hidden text-xs font-semibold text-pink-700 bg-pink-50 border border-pink-200 rounded-xl px-3 py-2">
                            </p>

                            @if ($user?->address)
                                <div id="saved-default-address-box"
                                    class="p-3.5 rounded-xl bg-pink-50 border border-pink-200 text-xs space-y-1">
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold text-[#7A003C] uppercase text-[10px]">Default Registered
                                            Address</span>
                                        <span
                                            class="px-2 py-0.5 rounded bg-white border border-pink-300 text-[#7A003C] font-bold text-[10px] uppercase">{{ $user->address_type ?: 'home' }}</span>
                                    </div>
                                    <p class="font-bold text-slate-900">{{ $user->name }} &bull; {{ $user->phone }}</p>
                                    <p class="text-slate-700">{{ $user->address }}, {{ $user->city }} -
                                        {{ $user->pincode }}</p>
                                </div>
                            @endif

                            {{-- Hidden / Selectable Size & Color in Checkout --}}
                            @if (!empty($availableSizes) || !empty($availableColors))
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    @if (!empty($availableSizes))
                                        <div>
                                            <label class="block text-xs font-bold text-slate-700 mb-1">Confirm Clothes Size *</label>
                                            <select name="selected_size" id="buy_selected_size"
                                                onchange="const el = document.getElementById('left-selected-size-text'); if(el) el.textContent = this.value;"
                                                class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 font-bold text-[#7A003C] uppercase outline-none focus:border-pink-500">
                                                @foreach ($availableSizes as $sz)
                                                    <option value="{{ $sz }}" @selected($activeSize === $sz)>Size: {{ $sz }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @else
                                        <input type="hidden" name="selected_size" id="buy_selected_size" value="{{ $activeSize }}">
                                    @endif

                                    @if (!empty($availableColors))
                                        <div>
                                            <label class="block text-xs font-bold text-slate-700 mb-1">Confirm Color *</label>
                                            <select name="selected_color" id="buy_selected_color"
                                                onchange="const el = document.getElementById('left-selected-color-text'); if(el) el.textContent = this.value;"
                                                class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 font-bold text-[#7A003C] outline-none focus:border-pink-500">
                                                @foreach ($availableColors as $clr)
                                                    <option value="{{ $clr }}" @selected($activeColor === $clr)>Color: {{ $clr }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @else
                                        <input type="hidden" name="selected_color" id="buy_selected_color" value="{{ $activeColor }}">
                                    @endif
                                </div>
                            @else
                                <input type="hidden" name="selected_size" id="buy_selected_size" value="{{ $activeSize }}">
                                <input type="hidden" name="selected_color" id="buy_selected_color" value="{{ $activeColor }}">
                            @endif

                            {{-- Address Type (Home / Work / Office) --}}
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">Address Type *</label>
                                <div class="flex flex-wrap gap-2.5">
                                    @foreach (['home' => ['label' => 'Home', 'icon' => 'fa-house'], 'work' => ['label' => 'Work', 'icon' => 'fa-briefcase'], 'office' => ['label' => 'Office', 'icon' => 'fa-building']] as $typeKey => $typeMeta)
                                        <label
                                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-300 bg-gray-50 hover:border-pink-500 text-xs font-bold text-[#7A003C] cursor-pointer">
                                            <input type="radio" name="address_type" value="{{ $typeKey }}"
                                                @checked($defaultAddrType === $typeKey) class="text-[#7A003C] focus:ring-pink-500">
                                            <i class="fa-solid {{ $typeMeta['icon'] }} text-pink-600"></i>
                                            <span>{{ $typeMeta['label'] }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Full Name *</label>
                                    <input type="text" id="addr_name" name="buyer_name"
                                        value="{{ old('buyer_name', $user?->name) }}" required
                                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Contact Number *</label>
                                    <input type="text" id="addr_phone" name="buyer_phone"
                                        value="{{ old('buyer_phone', $user?->phone) }}" required
                                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">House No. / Building Name
                                        *</label>
                                    <input type="text" id="addr_house" name="house_no"
                                        value="{{ old('house_no', $user?->address) }}" required
                                        placeholder="e.g. House 24, Shanti Niwas"
                                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Road Name / Area / Colony
                                        *</label>
                                    <input type="text" id="addr_road" name="road_area"
                                        value="{{ old('road_area', $user?->city) }}" required
                                        placeholder="e.g. MG Road, Civil Lines"
                                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Pincode *</label>
                                    <input type="text" id="addr_pincode" name="pincode"
                                        value="{{ old('pincode', $user?->pincode) }}" required placeholder="e.g. 201301"
                                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Subdistrict / Block
                                        *</label>
                                    <input type="text" id="addr_subdistrict" name="subdistrict"
                                        value="{{ old('subdistrict', $user?->subdistrict ?: $user?->city) }}" required
                                        placeholder="e.g. Dadri / Sadar"
                                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">District *</label>
                                    <input type="text" id="addr_district" name="district"
                                        value="{{ old('district', $user?->district ?: $user?->city) }}" required
                                        placeholder="e.g. Gautam Buddha Nagar"
                                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Email</label>
                                    <input type="email" name="buyer_email"
                                        value="{{ old('buyer_email', $user?->email) }}" required
                                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Quantity *</label>
                                    <input type="number" id="buy_qty" name="quantity"
                                        value="{{ old('quantity', $qty) }}" min="1"
                                        max="{{ $product->stock_quantity ?: 100000 }}" required
                                        oninput="updateOrderSummaryPrices()"
                                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                                </div>
                            </div>

                            <button type="button" onclick="saveAddressAndShowSummary()"
                                class="w-full py-3 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-extrabold text-sm transition">
                                Save Address &amp; View Order Summary &rarr;
                            </button>
                        </div>

                        {{-- STEP 2: ORDER SUMMARY & CONTINUE TO RAZORPAY --}}
                        <div id="step-2-summary" class="hidden space-y-4">
                            <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                                <h2 class="text-lg font-extrabold text-[#7A003C]">2. Order Summary</h2>
                                <button type="button" onclick="backToAddress()"
                                    class="text-xs font-bold text-pink-600 hover:underline">Change Address</button>
                            </div>

                            {{-- Delivery Address Preview --}}
                            <div class="p-3.5 rounded-xl bg-gray-50 border border-gray-200 text-xs space-y-1">
                                <span class="font-bold text-slate-500 uppercase text-[10px]">Deliver To:</span>
                                <p id="summary-address-text" class="font-semibold text-slate-900"></p>
                            </div>

                            {{-- Price Details --}}
                            <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 space-y-2 text-sm">
                                <h3 class="font-extrabold text-[#7A003C] text-xs uppercase">Price Details</h3>
                                <div class="flex justify-between">
                                    <span class="text-slate-600">Product Price (<span
                                            id="summary-qty">{{ $qty }}</span> item)</span>
                                    <span id="summary-mrp">&#8377;{{ number_format($oldPrice * $qty, 2) }}</span>
                                </div>
                                <div class="flex justify-between text-emerald-700">
                                    <span>Total Discount</span>
                                    <span id="summary-discount">-
                                        &#8377;{{ number_format(($oldPrice - $unitPrice) * $qty, 2) }}</span>
                                </div>
                                <div
                                    class="flex justify-between text-base font-extrabold text-[#7A003C] pt-2 border-t border-gray-200">
                                    <span>Order Total Price</span>
                                    <span id="summary-total">&#8377;{{ number_format($unitPrice * $qty, 2) }}</span>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Payment Method *</label>
                                <input type="hidden" id="payment_method_select" name="payment_method" value="online">
                                <div class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-pink-200 bg-pink-50/60 font-bold text-[#7A003C] flex items-center justify-between">
                                    <span><i class="fa-solid fa-shield-halved mr-1.5 text-emerald-600"></i>Pay Online via Razorpay (UPI / Card / NetBanking)</span>
                                    <span class="text-[11px] font-extrabold text-emerald-700">100% Secure</span>
                                </div>
                            </div>

                            <button id="checkout-submit-btn" type="submit"
                                class="w-full py-3.5 px-6 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-extrabold text-sm shadow transition">
                                Continue &amp; Pay Now
                            </button>
                        </div>
                    </form>

                    {{-- Hidden CSRF-Protected Razorpay Callback Forms --}}
                    <form id="rzp-verify-form" action="{{ route('payment.verify') }}" method="POST" class="hidden">
                        @csrf
                        <input type="hidden" name="payment_id" id="rzp_verify_payment_id">
                        <input type="hidden" name="razorpay_order_id" id="rzp_verify_order_id">
                        <input type="hidden" name="razorpay_payment_id" id="rzp_verify_rzp_payment_id">
                        <input type="hidden" name="razorpay_signature" id="rzp_verify_signature">
                    </form>

                    <form id="rzp-pending-form" action="{{ route('payment.markPending') }}" method="POST"
                        class="hidden">
                        @csrf
                        <input type="hidden" name="payment_id" id="rzp_pending_payment_id">
                    </form>

                    <form id="rzp-failed-form" action="{{ route('payment.markFailed') }}" method="POST"
                        class="hidden">
                        @csrf
                        <input type="hidden" name="payment_id" id="rzp_failed_payment_id">
                        <input type="hidden" name="razorpay_payment_id" id="rzp_failed_rzp_payment_id">
                    </form>
                @endif
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <script>
        const unitPrice = {{ $unitPrice }};
        const oldUnitPrice = {{ $oldPrice }};

        function toggleNewAddress() {
            document.getElementById('addr_house').value = '';
            document.getElementById('addr_road').value = '';
            document.getElementById('addr_pincode').value = '';
            document.getElementById('addr_subdistrict').value = '';
            document.getElementById('addr_district').value = '';
            document.getElementById('saved-default-address-box')?.classList.add('hidden');
        }

        function fetchCurrentLocationAddress() {
            const statusBox = document.getElementById('gps-status-msg');
            const btn = document.getElementById('fetch-gps-btn');

            if (!navigator.geolocation) {
                alert('Geolocation is not supported by your browser.');
                return;
            }

            if (statusBox) {
                statusBox.textContent = 'Detecting your current location via GPS... Please allow location access.';
                statusBox.classList.remove('hidden');
            }
            if (btn) btn.disabled = true;

            navigator.geolocation.getCurrentPosition(
                async function(pos) {
                        try {
                            const lat = pos.coords.latitude;
                            const lon = pos.coords.longitude;
                            const url =
                                `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lon}`;
                            const resp = await fetch(url, {
                                headers: {
                                    'Accept': 'application/json'
                                }
                            });
                            const data = await resp.json();
                            const addr = data.address || {};

                            const roadParts = [addr.road, addr.neighbourhood, addr.suburb, addr.village].filter(
                                Boolean);
                            const roadValue = roadParts.join(', ') || data.display_name || '';
                            const subdistrictValue = addr.county || addr.state_district || addr.town || addr.city || '';
                            const districtValue = addr.city || addr.state_district || addr.state || '';
                            const pinValue = addr.postcode || '';

                            if (roadValue) document.getElementById('addr_road').value = roadValue.substring(0, 180);
                            if (pinValue) document.getElementById('addr_pincode').value = pinValue;
                            if (subdistrictValue) document.getElementById('addr_subdistrict').value = subdistrictValue;
                            if (districtValue) document.getElementById('addr_district').value = districtValue;

                            if (statusBox) {
                                statusBox.textContent =
                                    'Location fetched! Please enter your House No. / Building Name and verify details.';
                            }
                        } catch (e) {
                            if (statusBox) {
                                statusBox.textContent =
                                    'Location coordinates found, but address lookup failed. Please type your address manually.';
                            }
                        } finally {
                            if (btn) btn.disabled = false;
                        }
                    },
                    function(err) {
                        if (btn) btn.disabled = false;
                        if (statusBox) {
                            statusBox.textContent = 'Could not access GPS location (' + (err.message ||
                                'Permission denied') + '). Please type address manually.';
                        }
                    }, {
                        enableHighAccuracy: true,
                        timeout: 10000
                    }
            );
        }

        function updateOrderSummaryPrices() {
            const q = Math.max(1, parseInt(document.getElementById('buy_qty')?.value || '1', 10));
            const cartQtyInput = document.getElementById('buy-left-cart-qty');
            if (cartQtyInput) cartQtyInput.value = q;

            const mrp = oldUnitPrice * q;
            const total = unitPrice * q;
            const disc = Math.max(0, mrp - total);

            document.getElementById('summary-qty').textContent = q;
            document.getElementById('summary-mrp').textContent = '₹' + mrp.toFixed(2);
            document.getElementById('summary-discount').textContent = '- ₹' + disc.toFixed(2);
            document.getElementById('summary-total').textContent = '₹' + total.toFixed(2);
        }

        function saveAddressAndShowSummary() {
            const name = document.getElementById('addr_name').value.trim();
            const phone = document.getElementById('addr_phone').value.trim();
            const house = document.getElementById('addr_house').value.trim();
            const road = document.getElementById('addr_road').value.trim();
            const pin = document.getElementById('addr_pincode').value.trim();
            const sub = document.getElementById('addr_subdistrict').value.trim();
            const dist = document.getElementById('addr_district').value.trim();

            if (!name || !phone || !house || !road || !pin || !sub || !dist) {
                alert('Please fill all delivery address fields before continuing.');
                return;
            }

            const addrType = document.querySelector('input[name="address_type"]:checked')?.value || 'home';
            const chosenSize = document.getElementById('buy_selected_size')?.value || '';
            const chosenColor = document.getElementById('buy_selected_color')?.value || '';
            const sizeText = chosenSize ? ` | Size: ${chosenSize.toUpperCase()}` : '';
            const colorText = chosenColor ? ` | Color: ${chosenColor}` : '';

            document.getElementById('summary-address-text').textContent =
                `[${addrType.toUpperCase()}] ${name} (${phone}) — ${house}, ${road}, ${sub}, ${dist} - ${pin}${sizeText}${colorText}`;

            updateOrderSummaryPrices();
            document.getElementById('step-1-address').classList.add('hidden');
            document.getElementById('step-2-summary').classList.remove('hidden');
            document.getElementById('step-pill-2').classList.replace('bg-gray-200', 'bg-[#7A003C]');
            document.getElementById('step-pill-2').classList.replace('text-slate-600', 'text-white');
        }

        function backToAddress() {
            document.getElementById('step-2-summary').classList.add('hidden');
            document.getElementById('step-1-address').classList.remove('hidden');
        }

        (function() {
            const form = document.getElementById('buy-checkout-form');
            if (!form) return;

            const methodSelect = document.getElementById('payment_method_select');
            const submitBtn = document.getElementById('checkout-submit-btn');
            const errorBox = document.getElementById('checkout-error-box');
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

            function showError(msg) {
                if (!errorBox) return;
                errorBox.textContent = msg;
                errorBox.classList.remove('hidden');
            }

            form.addEventListener('submit', async function(e) {
                if (!methodSelect || methodSelect.value !== 'online') {
                    return;
                }

                e.preventDefault();
                errorBox?.classList.add('hidden');

                if (typeof Razorpay === 'undefined') {
                    showError(
                        'Razorpay Checkout script failed to load. Please check your internet connection and retry.'
                    );
                    return;
                }

                const originalText = submitBtn.textContent;
                submitBtn.disabled = true;
                submitBtn.textContent = 'Opening Razorpay Payment...';

                try {
                    const res = await fetch(@json(route('payment.createOrder', $product)), {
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
                        showError(firstErr || payload?.message || 'Unable to start Razorpay checkout.');
                        submitBtn.disabled = false;
                        submitBtn.textContent = originalText;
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
                        theme: {
                            color: '#7A003C'
                        },
                        handler: function(response) {
                            paymentHandled = true;
                            document.getElementById('rzp_verify_payment_id').value = payload
                                .payment_id;
                            document.getElementById('rzp_verify_order_id').value = response
                                .razorpay_order_id;
                            document.getElementById('rzp_verify_rzp_payment_id').value =
                                response.razorpay_payment_id;
                            document.getElementById('rzp_verify_signature').value = response
                                .razorpay_signature;
                            document.getElementById('rzp-verify-form').submit();
                        },
                        modal: {
                            ondismiss: function() {
                                if (paymentHandled) return;
                                document.getElementById('rzp_pending_payment_id').value =
                                    payload.payment_id;
                                document.getElementById('rzp-pending-form').submit();
                            }
                        }
                    });

                    rzp.on('payment.failed', function(response) {
                        paymentHandled = true;
                        document.getElementById('rzp_failed_payment_id').value = payload.payment_id;
                        document.getElementById('rzp_failed_rzp_payment_id').value = response?.error
                            ?.metadata?.payment_id || '';
                        document.getElementById('rzp-failed-form').submit();
                    });
                    rzp.open();
                } catch (err) {
                    showError('Network error while connecting to Razorpay.');
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            });
        })();
    </script>
@endpush
