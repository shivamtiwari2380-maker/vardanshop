@extends('admin.layout')

@section('admin_content')
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-4 bg-white rounded-2xl border border-gray-200 p-5 shadow-sm h-fit">
        <h2 class="font-bold text-[#7A003C] mb-4">Add New Subcategory</h2>
        <form action="{{ route('admin.subcategories.store') }}" method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="font-bold text-slate-700 block mb-1">Parent Category *</label>
                <select name="category_id" required class="w-full px-3 py-2 rounded-xl border border-gray-300">
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Subcategory Name *</label>
                <input type="text" name="name" required placeholder="e.g. Ethnic Wear / Western Dress" class="w-full px-3 py-2 rounded-xl border border-gray-300">
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Subcategory Image (Shown on Home Strip)</label>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="w-full text-xs">
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Description</label>
                <textarea name="description" rows="2" class="w-full px-3 py-2 rounded-xl border border-gray-300"></textarea>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <input type="number" name="sort_order" value="0" placeholder="Order" class="px-3 py-2 rounded-xl border border-gray-300">
                <label class="flex items-center gap-2 font-bold text-slate-700">
                    <input type="checkbox" name="is_active" value="1" checked> Active
                </label>
            </div>
            <input type="text" name="meta_keywords" placeholder="SEO Keywords" class="w-full px-3 py-2 rounded-xl border border-gray-300">
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white font-bold text-sm transition">Add Subcategory</button>
        </form>
    </div>

    <div class="lg:col-span-8 space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="font-bold text-[#7A003C]">Subcategories ({{ $subcategories->count() }})</h2>
            <form method="GET" class="flex gap-2 text-xs">
                <select name="category_id" onchange="this.form.submit()" class="px-3 py-1.5 rounded-lg border border-gray-300">
                    <option value="">All Categories</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" @selected(request('category_id') == $cat->id)>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        @foreach($subcategories as $sub)
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
                <form action="{{ route('admin.subcategories.update', $sub) }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center text-xs">
                    @csrf
                    @method('PUT')
                    <div class="sm:col-span-1">
                        <img src="{{ $sub->imageUrl() }}" alt="{{ $sub->name }}" class="w-10 h-10 rounded-lg object-cover border border-gray-200">
                    </div>
                    <div class="sm:col-span-3">
                        <select name="category_id" class="w-full px-2 py-1.5 rounded-lg border border-gray-300">
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" @selected($sub->category_id === $cat->id)>{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-3">
                        <input type="text" name="name" value="{{ $sub->name }}" required class="w-full px-2.5 py-1.5 rounded-lg border border-gray-300 font-bold">
                    </div>
                    <div class="sm:col-span-2">
                        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="w-full text-[10px]">
                    </div>
                    <div class="sm:col-span-3 flex items-center justify-end gap-2">
                        <label class="inline-flex items-center gap-1">
                            <input type="checkbox" name="is_active" value="1" @checked($sub->is_active)> Active
                        </label>
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#7A003C] hover:bg-pink-500 text-white font-bold">Save</button>
                    </div>
                </form>
                <div class="flex items-center justify-between mt-2 text-[11px] text-slate-500">
                    <span>{{ $sub->products_count }} products</span>
                    @if($sub->products_count === 0)
                        <form action="{{ route('admin.subcategories.destroy', $sub) }}" method="POST" onsubmit="return confirm('Delete subcategory?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-rose-600 font-bold hover:underline">Delete</button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
