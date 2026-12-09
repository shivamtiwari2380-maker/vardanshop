@extends('admin.layout')

@section('admin_content')
<div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
        <h2 class="font-bold text-[#7A003C]">Manage All Products</h2>
        <div class="flex items-center gap-3">
            <a href="{{ route('seller.listings.create') }}" class="px-3.5 py-1.5 rounded-lg bg-[#7A003C] hover:bg-pink-500 text-white text-xs font-bold transition">+ Add New Product</a>
            <form method="GET" class="flex gap-2 text-xs">
                <select name="status" onchange="this.form.submit()" class="px-3 py-1.5 rounded-lg border border-gray-300">
                    <option value="">All Statuses</option>
                    <option value="approved" @selected(request('status') === 'approved')>Approved</option>
                    <option value="pending" @selected(request('status') === 'pending')>Pending</option>
                    <option value="rejected" @selected(request('status') === 'rejected')>Rejected</option>
                </select>
            </form>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-gray-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Seller / Company</th>
                    <th class="px-4 py-3">Price / MRP</th>
                    <th class="px-4 py-3">Availability</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Featured</th>
                    <th class="px-4 py-3 text-right">Control</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($products as $product)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2.5">
                                <img src="{{ $product->imageUrl() }}" alt="" class="w-10 h-10 rounded-lg object-cover border border-gray-200 shrink-0">
                                <div>
                                    <a href="{{ route('products.show', $product) }}" class="font-bold text-slate-900 hover:text-pink-600">{{ Str::limit($product->title, 40) }}</a>
                                    <span class="block text-slate-500">{{ $product->category?->name }} &rsaquo; {{ $product->subcategory?->name }}</span>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-slate-700">
                            <strong>{{ $product->user?->name }}</strong>
                            <span class="block text-slate-500">{{ $product->displayCompanyName() }}</span>
                        </td>
                        <td class="px-4 py-3 font-bold text-[#7A003C]">
                            &#8377;{{ number_format((float) $product->price, 0) }}
                            @if($product->old_price)
                                <span class="block text-[11px] text-slate-400 line-through font-normal">&#8377;{{ number_format((float) $product->old_price, 0) }}</span>
                            @endif
                        </td>
                        <td colspan="4" class="px-4 py-3">
                            <form action="{{ route('admin.products.control', $product) }}" method="POST" class="flex flex-wrap items-center gap-2 justify-end">
                                @csrf
                                @method('PUT')
                                <select name="availability_status" class="px-2 py-1 rounded-lg border border-gray-300">
                                    @foreach(['available', 'wholesale_ready', 'limited_stock', 'out_of_stock'] as $av)
                                        <option value="{{ $av }}" @selected($product->availability_status === $av)>{{ $av }}</option>
                                    @endforeach
                                </select>
                                <select name="status" class="px-2 py-1 rounded-lg border border-gray-300">
                                    @foreach(['approved', 'pending', 'rejected'] as $st)
                                        <option value="{{ $st }}" @selected($product->status === $st)>{{ $st }}</option>
                                    @endforeach
                                </select>
                                <label class="inline-flex items-center gap-1">
                                    <input type="checkbox" name="is_featured" value="1" @checked($product->is_featured)> Featured
                                </label>
                                <button type="submit" class="px-3 py-1 rounded-lg bg-[#7A003C] hover:bg-pink-500 text-white font-bold transition">Save</button>
                                <a href="{{ route('seller.listings.edit', $product) }}" class="px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 text-slate-700 font-bold">Full Edit</a>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $products->links() }}</div>
</div>
@endsection
