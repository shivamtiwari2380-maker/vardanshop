@extends('layouts.app')

@section('content')
@php
    $user = auth()->user();
    $currentTab = $activeTab ?? ($user->isSeller() ? 'products' : 'profile');
@endphp
<div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-[#0B1F4D]">
                @if($user->role === 'seller')
                    My Account &amp; Seller Dashboard
                @elseif($user->isAdmin())
                    My Account &amp; Admin Listings
                @else
                    My Account &amp; Orders
                @endif
            </h1>
            <p class="text-xs text-slate-600 mt-1">
                Manage your Profile, Orders, Delivery Address{{ $user->isSeller() ? ', and Seller Products' : '' }} — just like Flipkart!
            </p>
        </div>
        @if($user->isSeller())
            <a href="{{ route('seller.listings.create') }}" class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-[#0B1F4D] hover:bg-sky-500 text-white text-sm font-bold shadow-sm transition">
                + Add New Product
            </a>
        @endif
    </div>

    {{-- Flipkart-style Account Navigation Tabs --}}
    <div class="flex flex-wrap items-center gap-2 bg-white p-2 rounded-2xl border border-gray-200 shadow-sm">
        <a href="{{ route('seller.dashboard', ['tab' => 'profile']) }}"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition {{ $currentTab === 'profile' ? 'bg-[#0B1F4D] text-white shadow-sm' : 'text-slate-700 hover:bg-sky-50 hover:text-sky-600' }}">
            <i class="fa-regular fa-id-badge"></i> My Profile
        </a>
        <a href="{{ route('seller.dashboard', ['tab' => 'orders']) }}"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition {{ $currentTab === 'orders' ? 'bg-[#0B1F4D] text-white shadow-sm' : 'text-slate-700 hover:bg-sky-50 hover:text-sky-600' }}">
            <i class="fa-solid fa-box-open"></i> My Orders ({{ $myOrders->count() }})
        </a>
        <a href="{{ route('seller.dashboard', ['tab' => 'address']) }}"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition {{ $currentTab === 'address' ? 'bg-[#0B1F4D] text-white shadow-sm' : 'text-slate-700 hover:bg-sky-50 hover:text-sky-600' }}">
            <i class="fa-solid fa-location-dot"></i> Address
        </a>
        @if($user->isSeller())
            <a href="{{ route('seller.dashboard', ['tab' => 'products']) }}"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition {{ $currentTab === 'products' ? 'bg-[#0B1F4D] text-white shadow-sm' : 'text-slate-700 hover:bg-sky-50 hover:text-sky-600' }}">
                <i class="fa-solid fa-store"></i> Seller Products ({{ $listings->total() }})
            </a>
        @endif
    </div>

    {{-- TAB: MY PROFILE --}}
    @if($currentTab === 'profile')
        <section class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 sm:p-6 max-w-2xl space-y-4">
            <h2 class="text-lg font-extrabold text-[#0B1F4D] border-b border-gray-100 pb-2">
                <i class="fa-regular fa-id-badge text-sky-500 mr-1.5"></i>Personal Profile Information
            </h2>
            <form action="{{ route('account.profile.update') }}" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Full Name *</label>
                        <input type="text" name="name" value="{{ old('name', $user->name) }}" required
                               class="w-full px-3.5 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-sky-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Email Address *</label>
                        <input type="email" name="email" value="{{ old('email', $user->email) }}" required
                               class="w-full px-3.5 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-sky-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Mobile Number *</label>
                        <input type="text" name="phone" value="{{ old('phone', $user->phone) }}" required
                               class="w-full px-3.5 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-sky-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Gender</label>
                        <select name="gender" class="w-full px-3.5 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-sky-500">
                            <option value="">Select Gender</option>
                            <option value="male" @selected(old('gender', $user->gender) === 'male')>Male</option>
                            <option value="female" @selected(old('gender', $user->gender) === 'female')>Female</option>
                            <option value="other" @selected(old('gender', $user->gender) === 'other')>Other</option>
                        </select>
                    </div>
                </div>
                <div class="pt-1 flex items-center justify-between">
                    <span class="text-xs text-slate-500">Role: <strong class="uppercase text-[#0B1F4D]">{{ $user->role }}</strong></span>
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#0B1F4D] hover:bg-sky-500 text-white text-sm font-bold transition">
                        Save Profile
                    </button>
                </div>
            </form>
        </section>
    @endif

    {{-- TAB: SAVED ADDRESS --}}
    @if($currentTab === 'address')
        <section class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 sm:p-6 max-w-2xl space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                <h2 class="text-lg font-extrabold text-[#0B1F4D]">
                    <i class="fa-solid fa-location-dot text-sky-500 mr-1.5"></i>Manage Delivery Address
                </h2>
                <button type="button" onclick="fetchAccountGpsLocation()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-sky-50 border border-sky-300 text-[#0B1F4D] hover:bg-sky-500 hover:text-white text-xs font-bold transition">
                    <i class="fa-solid fa-location-crosshairs"></i> Use Current Location
                </button>
            </div>
            <p id="acc-gps-status" class="hidden text-xs font-semibold text-sky-700 bg-sky-50 border border-sky-200 rounded-xl px-3 py-2"></p>

            <form action="{{ route('account.address.update') }}" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Address Type *</label>
                    <div class="flex flex-wrap gap-2.5">
                        @php $accAddrType = old('address_type', $user->address_type ?: 'home'); @endphp
                        @foreach(['home' => 'Home', 'work' => 'Work', 'office' => 'Office'] as $tKey => $tLabel)
                            <label class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-300 bg-gray-50 text-xs font-bold text-[#0B1F4D] cursor-pointer">
                                <input type="radio" name="address_type" value="{{ $tKey }}" @checked($accAddrType === $tKey)>
                                <span>{{ $tLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">House No., Building, Road / Area *</label>
                    <input type="text" id="acc_address" name="address" value="{{ old('address', $user->address) }}" required
                           class="w-full px-3.5 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-sky-500">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">City *</label>
                        <input type="text" id="acc_city" name="city" value="{{ old('city', $user->city) }}" required
                               class="w-full px-3.5 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-sky-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Pincode *</label>
                        <input type="text" id="acc_pincode" name="pincode" value="{{ old('pincode', $user->pincode) }}" required
                               class="w-full px-3.5 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-sky-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Subdistrict / Block</label>
                        <input type="text" id="acc_subdistrict" name="subdistrict" value="{{ old('subdistrict', $user->subdistrict) }}"
                               class="w-full px-3.5 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-sky-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">District</label>
                        <input type="text" id="acc_district" name="district" value="{{ old('district', $user->district) }}"
                               class="w-full px-3.5 py-2 text-sm rounded-xl border border-gray-300 outline-none focus:border-sky-500">
                    </div>
                </div>

                <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#0B1F4D] hover:bg-sky-500 text-white text-sm font-bold transition">
                    Save Default Address
                </button>
            </form>
        </section>

        <script>
            function fetchAccountGpsLocation() {
                const msg = document.getElementById('acc-gps-status');
                if (!navigator.geolocation) {
                    alert('Geolocation is not supported by your browser.');
                    return;
                }
                if (msg) { msg.textContent = 'Detecting location via GPS...'; msg.classList.remove('hidden'); }
                navigator.geolocation.getCurrentPosition(async function (pos) {
                    try {
                        const r = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${pos.coords.latitude}&lon=${pos.coords.longitude}`, { headers: { 'Accept': 'application/json' } });
                        const d = await r.json();
                        const a = d.address || {};
                        const road = [a.road, a.neighbourhood, a.suburb, a.village].filter(Boolean).join(', ');
                        if (road) document.getElementById('acc_address').value = road;
                        if (a.city || a.town || a.village) document.getElementById('acc_city').value = a.city || a.town || a.village;
                        if (a.postcode) document.getElementById('acc_pincode').value = a.postcode;
                        if (a.county || a.town) document.getElementById('acc_subdistrict').value = a.county || a.town;
                        if (a.state_district || a.city) document.getElementById('acc_district').value = a.state_district || a.city;
                        if (msg) msg.textContent = 'Location fetched! Add house number if needed and click Save.';
                    } catch (e) {
                        if (msg) msg.textContent = 'Could not fetch address details automatically.';
                    }
                }, function () {
                    if (msg) msg.textContent = 'Location permission denied. Please enter address manually.';
                });
            }
        </script>
    @endif

    @if($user->isSeller() && $currentTab === 'products')
    {{-- Seller Uploaded Products --}}
    <section class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
            <h2 class="font-bold text-[#0B1F4D]">My Uploaded Products ({{ $listings->total() }})</h2>
            <span class="text-xs text-sky-600 font-semibold">Admin Approval Required for Seller Listings</span>
        </div>
        @if($listings->isEmpty())
            <div class="p-8 text-center text-sm text-slate-500">
                No products uploaded yet. <a href="{{ route('seller.listings.create') }}" class="text-sky-600 font-bold hover:underline">Add your first product</a>.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-gray-50 text-xs text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Price / MRP</th>
                            <th class="px-4 py-3">Stock</th>
                            <th class="px-4 py-3">Approval Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($listings as $item)
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <img src="{{ $item->imageUrl() }}" alt="" class="w-10 h-10 rounded-lg object-cover border border-gray-200">
                                        <div>
                                            <a href="{{ route('products.show', $item) }}" class="font-bold text-slate-900 hover:text-sky-600">{{ Str::limit($item->title, 40) }}</a>
                                            <span class="block text-xs text-slate-500">{{ $item->category?->name }} &rsaquo; {{ $item->subcategory?->name }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 font-bold text-[#0B1F4D]">
                                    &#8377;{{ number_format((float) $item->price, 0) }}
                                    @if($item->old_price)
                                        <span class="text-xs text-slate-400 line-through font-normal">&#8377;{{ number_format((float) $item->old_price, 0) }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-xs font-semibold">
                                    {{ $item->stock_quantity ?? 'Unlimited' }} ({{ $item->inStock() ? 'In Stock' : 'Out of Stock' }})
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <span class="px-2.5 py-0.5 rounded-full font-bold uppercase {{ $item->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($item->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                                        {{ $item->status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                    <a href="{{ route('seller.listings.edit', $item) }}" class="text-xs font-bold text-sky-600 hover:underline">Edit</a>
                                    <form action="{{ route('seller.listings.destroy', $item) }}" method="POST" class="inline" onsubmit="return confirm('Delete this product?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-bold text-rose-600 hover:underline">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $listings->links() }}</div>
        @endif
    </section>

    {{-- Orders Received by Seller (with Seller Cancel Option) --}}
    <section class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-3">
        <h2 class="font-bold text-[#0B1F4D]">Orders Received on My Products</h2>
        @forelse($ordersForSeller as $ord)
            <div class="p-3.5 rounded-xl border border-gray-200 bg-gray-50 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div>
                    <strong class="text-slate-900">{{ $ord->order_number }}</strong> — {{ Str::limit($ord->product?->title, 40) }} (&times;{{ $ord->quantity }})
                    <p class="text-slate-600 mt-0.5">
                        Buyer: <strong>{{ $ord->buyer_name }}</strong> ({{ $ord->buyer_phone }}) &bull;
                        Total: <strong>&#8377;{{ number_format((float) $ord->total_amount, 2) }}</strong> &bull;
                        Status: <strong class="uppercase">{{ $ord->order_status }}</strong>
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('orders.receipt', $ord->order_number) }}" class="px-3 py-1.5 rounded-lg bg-white border border-gray-300 font-bold text-[#0B1F4D]">Receipt</a>
                    @if(!in_array($ord->order_status, ['completed', 'cancelled'], true))
                        <form action="{{ route('orders.cancel', $ord->order_number) }}" method="POST" onsubmit="return confirm('Cancel this order?')">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold">Cancel Order</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-xs text-slate-500">No orders received yet.</p>
        @endforelse
    </section>
    @endif

    {{-- My Purchase Orders (With Buyer Cancel Button) --}}
    @if($currentTab === 'orders' || ($currentTab === 'products' && $user->isSeller()))
    <section class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-3">
        <h2 class="font-bold text-[#0B1F4D]">My Orders</h2>
        @forelse($myOrders as $ord)
            <div class="p-3.5 rounded-xl border border-gray-200 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div>
                    <strong class="text-slate-900">{{ $ord->order_number }}</strong> — {{ Str::limit($ord->product?->title, 40) }}
                    @if($ord->selected_size)
                        <span class="ml-1.5 px-2 py-0.5 rounded bg-sky-50 text-[#0B1F4D] border border-sky-200 font-bold uppercase text-[10px]">Size: {{ $ord->selected_size }}</span>
                    @endif
                    <p class="text-slate-500 mt-0.5">
                        Qty: {{ $ord->quantity }} &bull; Total: &#8377;{{ number_format((float) $ord->total_amount, 2) }} &bull;
                        Payment: <strong class="uppercase">{{ $ord->payment_status }}</strong> &bull;
                        Status: <strong class="uppercase {{ $ord->order_status === 'cancelled' ? 'text-rose-600' : 'text-emerald-700' }}">{{ $ord->order_status }}</strong>
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('orders.receipt', $ord->order_number) }}" class="px-3 py-1.5 rounded-lg bg-[#0B1F4D] hover:bg-sky-500 text-white font-bold transition">Receipt</a>
                    @if(!in_array($ord->order_status, ['completed', 'cancelled'], true))
                        <form action="{{ route('orders.cancel', $ord->order_number) }}" method="POST" onsubmit="return confirm('Are you sure you want to cancel this order? Seller will be notified by email.')">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold">Cancel</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-xs text-slate-500">You haven't placed any orders yet.</p>
        @endforelse
    </section>
    @endif
</div>
@endsection
