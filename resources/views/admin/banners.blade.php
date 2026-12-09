@extends('admin.layout')

@section('admin_content')
<div class="space-y-6">
    {{-- 4 Separate Hero Banner Upload Slots --}}
    <div class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-sm">
        <div class="mb-4">
            <h2 class="text-lg font-extrabold text-[#7A003C]">Home Page Hero Slider Banners (4 Separate Images)</h2>
            <p class="text-xs text-slate-600">Upload up to 4 banner images separately. They slide automatically every few seconds right above "Trending Deals" on the Home Page.</p>
        </div>

        <form action="{{ route('admin.banners.store') }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach([1, 2, 3, 4] as $slot)
                    @php $b = $banners->get($slot); @endphp
                    <div class="rounded-xl border border-gray-200 p-3.5 bg-gray-50 space-y-2.5 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-extrabold text-[#7A003C]">Banner Image {{ $slot }}</span>
                            @if($b)
                                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">Active</span>
                            @endif
                        </div>

                        @if($b)
                            <img src="{{ $b->imageUrl() }}" alt="Banner {{ $slot }}" class="w-full h-24 object-cover rounded-lg border border-gray-200 bg-white">
                        @else
                            <div class="w-full h-24 rounded-lg border border-dashed border-gray-300 bg-white flex items-center justify-center text-slate-400">No Image</div>
                        @endif

                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Upload Banner {{ $slot }}</label>
                            <input type="file" name="banner_{{ $slot }}" accept="image/jpeg,image/png,image/webp" class="w-full text-[11px]">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Title (Optional)</label>
                            <input type="text" name="title_{{ $slot }}" value="{{ $b->title ?? '' }}" placeholder="Banner {{ $slot }} heading" class="w-full px-2.5 py-1.5 rounded-lg border border-gray-300 bg-white">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Click Link URL (Optional)</label>
                            <input type="text" name="link_{{ $slot }}" value="{{ $b->link_url ?? '' }}" placeholder="/category/garments-apparel" class="w-full px-2.5 py-1.5 rounded-lg border border-gray-300 bg-white">
                        </div>
                    </div>
                @endforeach
            </div>

            <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white text-sm font-bold transition">
                Save All 4 Banner Images
            </button>
        </form>
    </div>

    {{-- Company Brand Icons for Home Marquee --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-4 bg-white rounded-2xl border border-gray-200 p-5 shadow-sm h-fit">
            <h2 class="font-bold text-[#7A003C] mb-1">Add Company Brand Icon</h2>
            <p class="text-[11px] text-slate-500 mb-4">Uploaded brand icons flow right-to-left in the Home Page marquee below Subcategories.</p>

            <form action="{{ route('admin.brands.store') }}" method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Company / Brand Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Raymond, Nike, Samsung" class="w-full px-3 py-2 rounded-xl border border-gray-300">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Brand Logo Image *</label>
                    <input type="file" name="image" required accept="image/jpeg,image/png,image/webp,image/svg+xml" class="w-full text-xs">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Sort Order</label>
                    <input type="number" name="sort_order" value="0" class="w-full px-3 py-2 rounded-xl border border-gray-300">
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-bold text-sm transition">
                    + Add Brand Logo
                </button>
            </form>
        </div>

        <div class="lg:col-span-8 bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
            <h2 class="font-bold text-[#7A003C] mb-4">Active Marquee Brand Icons ({{ $brands->count() }})</h2>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                @forelse($brands as $brand)
                    <div class="rounded-xl border border-gray-200 p-3 text-center bg-gray-50 space-y-2">
                        <img src="{{ $brand->imageUrl() }}" alt="{{ $brand->name }}" class="w-16 h-16 mx-auto rounded-xl object-contain bg-white border border-gray-200 p-1">
                        <strong class="block text-xs text-slate-800 truncate">{{ $brand->name }}</strong>
                        <form action="{{ route('admin.brands.destroy', $brand) }}" method="POST" onsubmit="return confirm('Remove this brand logo?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-[11px] font-bold text-rose-600 hover:underline">Remove</button>
                        </form>
                    </div>
                @empty
                    <p class="col-span-4 text-xs text-slate-500">No brand logos added yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
