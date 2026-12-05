@extends('admin.layout')

@section('admin_content')
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    {{-- Add New Category --}}
    <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm h-fit">
        <h2 class="font-bold text-slate-900 mb-4">Add New Category</h2>
        <form action="{{ route('admin.categories.store') }}" method="POST" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="font-bold text-slate-700 block mb-1">Category Name *</label>
                <input type="text" name="name" required placeholder="e.g. Agriculture & Seeds" class="w-full px-3 py-2 rounded-xl border border-slate-300">
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Description</label>
                <textarea name="description" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300"></textarea>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Sort Order</label>
                    <input type="number" name="sort_order" value="0" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                </div>
                <label class="flex items-center gap-2 mt-5 font-bold text-slate-700">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded text-indigo-600"> Active
                </label>
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">SEO Meta Title</label>
                <input type="text" name="meta_title" class="w-full px-3 py-2 rounded-xl border border-slate-300">
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">SEO Meta Keywords</label>
                <input type="text" name="meta_keywords" class="w-full px-3 py-2 rounded-xl border border-slate-300">
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm">Add Category</button>
        </form>
    </div>

    {{-- Categories List with Inline Edit --}}
    <div class="lg:col-span-8 space-y-3">
        <h2 class="font-bold text-slate-900">All Categories ({{ $categories->count() }}) — Edit Anytime</h2>
        @foreach($categories as $cat)
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
                <form action="{{ route('admin.categories.update', $cat) }}" method="POST" class="space-y-3 text-xs">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                        <div class="sm:col-span-4">
                            <label class="text-[10px] font-bold text-slate-500 uppercase">Name</label>
                            <input type="text" name="name" value="{{ $cat->name }}" required class="w-full px-3 py-1.5 rounded-lg border border-slate-300 font-bold text-slate-900">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="text-[10px] font-bold text-slate-500 uppercase">Order</label>
                            <input type="number" name="sort_order" value="{{ $cat->sort_order }}" class="w-full px-3 py-1.5 rounded-lg border border-slate-300">
                        </div>
                        <div class="sm:col-span-3">
                            <label class="text-[10px] font-bold text-slate-500 uppercase">Stats</label>
                            <p class="py-1.5 text-slate-600">{{ $cat->subcategories_count }} Subs &bull; {{ $cat->products_count }} Items</p>
                        </div>
                        <div class="sm:col-span-3 flex items-center justify-end gap-2 pt-3">
                            <label class="inline-flex items-center gap-1 font-semibold">
                                <input type="checkbox" name="is_active" value="1" @checked($cat->is_active)> Active
                            </label>
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-bold">Save</button>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <input type="text" name="description" value="{{ $cat->description }}" placeholder="Description" class="px-3 py-1.5 rounded-lg border border-slate-200">
                        <input type="text" name="meta_keywords" value="{{ $cat->meta_keywords }}" placeholder="SEO Keywords" class="px-3 py-1.5 rounded-lg border border-slate-200">
                    </div>
                </form>
                @if($cat->products_count === 0)
                    <form action="{{ route('admin.categories.destroy', $cat) }}" method="POST" class="mt-2 text-right" onsubmit="return confirm('Delete this category and its subcategories?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-[11px] font-bold text-rose-600 hover:underline">Delete Empty Category</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endsection
