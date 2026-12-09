@extends('admin.layout')

@section('admin_content')
<div class="space-y-6">
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <span class="text-xs text-slate-500">Categories / Subcategories</span>
            <p class="text-2xl font-extrabold text-[#7A003C] mt-1">{{ $stats['categories'] }} / {{ $stats['subcategories'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <span class="text-xs text-slate-500">Products (Pending Approval)</span>
            <p class="text-2xl font-extrabold text-amber-600 mt-1">{{ $stats['products'] }} ({{ $stats['pending_products'] }})</p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <span class="text-xs text-slate-500">Orders Placed</span>
            <p class="text-2xl font-extrabold text-emerald-700 mt-1">{{ $stats['orders'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <span class="text-xs text-slate-500">Total Users &amp; Sellers</span>
            <p class="text-2xl font-extrabold text-[#7A003C] mt-1">{{ $stats['users'] }} ({{ $stats['pending_sellers'] ?? 0 }} req)</p>
        </div>
    </div>

    {{-- Pending Seller Requests Waiting for Admin Approval --}}
    @if(isset($pendingSellers) && $pendingSellers->isNotEmpty())
    <div class="bg-white rounded-2xl border-2 border-emerald-400 p-5 shadow-sm space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">New Seller Requests</span>
                <h2 class="text-lg font-extrabold text-[#7A003C]">Pending Seller Approvals ({{ $pendingSellers->count() }})</h2>
            </div>
            <a href="{{ route('admin.wholesalers') }}" class="text-xs font-bold text-pink-600 hover:underline">Manage All Sellers &rarr;</a>
        </div>

        @foreach($pendingSellers as $ps)
            <div class="p-4 rounded-xl bg-emerald-50/60 border border-emerald-200 flex flex-col md:flex-row gap-4 items-start md:items-center justify-between">
                <div class="text-xs space-y-1">
                    <strong class="text-sm text-slate-900 block">{{ $ps->name }} &bull; {{ $ps->company_name }}</strong>
                    <span class="text-[#7A003C] font-bold block">GST: {{ $ps->gst_number ?: 'N/A' }}</span>
                    <span class="text-slate-600 block">Email: {{ $ps->email }} &bull; Mobile: {{ $ps->phone }} {{ $ps->city ? '• ' . $ps->city : '' }}</span>
                    @if($ps->address || $ps->district || $ps->pincode)
                        <span class="text-slate-600 block">Return Address: {{ collect([$ps->address, $ps->city, $ps->district, $ps->pincode ? 'PIN ' . $ps->pincode : null])->filter()->implode(', ') }}</span>
                    @endif
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <form action="{{ route('admin.wholesalers.approve', $ps) }}" method="POST" class="inline">
                        @csrf
                        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                            &#10003; Accept Seller
                        </button>
                    </form>
                    <form action="{{ route('admin.wholesalers.reject', $ps) }}" method="POST" class="inline" onsubmit="return confirm('Reject this seller request?')">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold">
                            Reject
                        </button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>
    @endif

    {{-- Quick 4-Banner Hero Slider Upload right inside Admin Dashboard --}}
    <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <div>
                <h2 class="text-base font-extrabold text-[#7A003C]">Home Page Hero Banner Slider (4 Separate Images)</h2>
                <p class="text-xs text-slate-500">Upload up to 4 banner images independently. They slide automatically above Trending Deals.</p>
            </div>
            <a href="{{ route('admin.banners') }}" class="text-xs font-bold text-pink-600 hover:underline">Manage Banners &amp; Brand Marquee &rarr;</a>
        </div>
        <form action="{{ route('admin.banners.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                @foreach([1, 2, 3, 4] as $slot)
                    @php $b = $banners->get($slot); @endphp
                    <div class="p-3 rounded-xl border border-gray-200 bg-gray-50 space-y-2 text-xs">
                        <span class="font-bold text-[#7A003C] block">Slider Banner {{ $slot }}</span>
                        @if($b)
                            <img src="{{ $b->imageUrl() }}" alt="Banner {{ $slot }}" class="w-full h-16 object-cover rounded-lg border border-gray-200">
                        @endif
                        <input type="file" name="banner_{{ $slot }}" accept="image/jpeg,image/png,image/webp" class="w-full text-[10px]">
                        <input type="text" name="title_{{ $slot }}" value="{{ $b->title ?? '' }}" placeholder="Banner {{ $slot }} title" class="w-full px-2 py-1 rounded-lg border border-gray-300 bg-white text-[11px]">
                    </div>
                @endforeach
            </div>
            <button type="submit" class="px-5 py-2 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white text-xs font-bold transition">
                Upload / Update Slider Banners
            </button>
        </form>
    </div>

    {{-- Pending Seller Products Waiting for Admin Approval --}}
    <div class="bg-white rounded-2xl border-2 border-amber-300 p-5 shadow-sm space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <span class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Admin Verification Queue</span>
                <h2 class="text-lg font-extrabold text-[#7A003C]">Pending Products from Sellers ({{ $pendingProducts->count() }})</h2>
            </div>
            <a href="{{ route('admin.products', ['status' => 'pending']) }}" class="text-xs font-bold text-pink-600 hover:underline">Manage All &rarr;</a>
        </div>

        @forelse($pendingProducts as $pp)
            <div class="p-4 rounded-xl bg-amber-50/60 border border-amber-200 flex flex-col md:flex-row gap-4 items-start md:items-center justify-between">
                <div class="flex items-start gap-3">
                    <img src="{{ $pp->imageUrl() }}" alt="{{ $pp->title }}" class="w-16 h-16 rounded-xl object-cover border border-gray-200 shrink-0">
                    <div class="text-xs space-y-1">
                        <strong class="text-sm text-slate-900 block">{{ $pp->title }}</strong>
                        <span class="text-pink-700 font-bold block">Seller: {{ $pp->user?->name }} ({{ $pp->displayCompanyName() }})</span>
                        <span class="text-slate-600 block">
                            {{ $pp->category?->name }} &rsaquo; {{ $pp->subcategory?->name }} &bull;
                            Price: <strong>&#8377;{{ number_format((float) $pp->price, 0) }}</strong>
                            @if($pp->old_price) <span class="line-through text-slate-400">&#8377;{{ number_format((float) $pp->old_price, 0) }}</span> @endif
                        </span>
                        <p class="text-slate-600">{{ Str::limit($pp->public_summary, 110) }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a href="{{ route('products.show', $pp) }}" target="_blank" class="px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-xs font-bold text-slate-700">Preview</a>
                    <form action="{{ route('admin.products.control', $pp) }}" method="POST" class="inline">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="info_unlock_price" value="{{ (int) $pp->effectiveUnlockPrice() }}">
                        <input type="hidden" name="availability_status" value="{{ $pp->availability_status }}">
                        <input type="hidden" name="status" value="approved">
                        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                            &#10003; Approve
                        </button>
                    </form>
                    <form action="{{ route('admin.products.control', $pp) }}" method="POST" class="inline">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="info_unlock_price" value="{{ (int) $pp->effectiveUnlockPrice() }}">
                        <input type="hidden" name="availability_status" value="{{ $pp->availability_status }}">
                        <input type="hidden" name="status" value="rejected">
                        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold">
                            Reject
                        </button>
                    </form>
                </div>
            </div>
        @empty
            <p class="text-xs text-slate-500">All seller products have been reviewed. No pending products right now.</p>
        @endforelse
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-bold text-[#7A003C]">Recent Uploaded Listings</h2>
                <a href="{{ route('admin.products') }}" class="text-xs font-bold text-pink-600 hover:underline">Manage All</a>
            </div>
            <div class="space-y-2.5 text-xs">
                @foreach($recentProducts as $p)
                    <div class="p-3 rounded-xl bg-gray-50 border border-gray-100 flex items-center justify-between gap-2">
                        <div>
                            <strong class="text-slate-900">{{ Str::limit($p->title, 40) }}</strong>
                            <p class="text-slate-500">{{ $p->category?->name }} &rsaquo; {{ $p->subcategory?->name }} &bull; Seller: {{ $p->user?->name }}</p>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $p->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $p->status }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-bold text-[#7A003C]">Recent Customer Orders</h2>
                <a href="{{ route('admin.orders') }}" class="text-xs font-bold text-pink-600 hover:underline">View All</a>
            </div>
            <div class="space-y-2.5 text-xs">
                @forelse($recentOrders as $ord)
                    <div class="p-3 rounded-xl bg-gray-50 border border-gray-100 flex items-center justify-between gap-2">
                        <div>
                            <strong class="text-slate-900">{{ $ord->order_number }}</strong> — {{ $ord->buyer_name }}
                            <p class="text-slate-500">{{ Str::limit($ord->product?->title, 38) }} (&times;{{ $ord->quantity }})</p>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $ord->payment_status === 'paid' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $ord->order_status }}</span>
                    </div>
                @empty
                    <p class="text-slate-500">No orders placed yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
