@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-6">
    <div class="bg-[#7A003C] text-white rounded-2xl p-4 mb-6 flex flex-wrap items-center justify-between gap-3 shadow-sm">
        <div>
            <span class="text-[11px] uppercase tracking-wider text-pink-300 font-bold">VardanShop Admin Control Panel</span>
            <h1 class="text-lg font-extrabold">Store Administration</h1>
        </div>
        <nav class="flex flex-wrap gap-2 text-xs font-bold">
            <a href="{{ route('admin.dashboard') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('admin.dashboard') ? 'bg-pink-500 text-white' : 'bg-white/10 text-slate-200 hover:bg-pink-500' }}">Overview</a>
            <a href="{{ route('admin.banners') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('admin.banners*') ? 'bg-pink-500 text-white' : 'bg-white/10 text-pink-300 hover:bg-pink-500' }}">Banners &amp; Brands</a>
            <a href="{{ route('admin.categories') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('admin.categories*') ? 'bg-pink-500 text-white' : 'bg-white/10 text-slate-200 hover:bg-pink-500' }}">Categories</a>
            <a href="{{ route('admin.subcategories') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('admin.subcategories*') ? 'bg-pink-500 text-white' : 'bg-white/10 text-slate-200 hover:bg-pink-500' }}">Subcategories</a>
            <a href="{{ route('admin.products') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('admin.products*') ? 'bg-pink-500 text-white' : 'bg-white/10 text-slate-200 hover:bg-pink-500' }}">Products</a>
            <a href="{{ route('admin.wholesalers') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('admin.wholesalers*') ? 'bg-pink-500 text-white' : 'bg-white/10 text-emerald-300 hover:bg-pink-500' }}">Sellers</a>
            <a href="{{ route('admin.orders') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('admin.orders*') ? 'bg-pink-500 text-white' : 'bg-white/10 text-slate-200 hover:bg-pink-500' }}">Orders</a>
            <a href="{{ route('admin.users') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('admin.users*') ? 'bg-pink-500 text-white' : 'bg-white/10 text-slate-200 hover:bg-pink-500' }}">Users</a>
            <a href="{{ route('admin.settings') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('admin.settings*') ? 'bg-pink-500 text-white' : 'bg-white/10 text-slate-200 hover:bg-pink-500' }}">Settings &amp; SEO</a>
        </nav>
    </div>

    @yield('admin_content')
</div>
@endsection
