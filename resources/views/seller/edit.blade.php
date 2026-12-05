@extends('layouts.app')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 shadow-sm">
        <h1 class="text-2xl font-extrabold text-slate-900 mb-6">Edit Listing: {{ $product->title }}</h1>

        <form action="{{ route('seller.listings.update', $product) }}" method="POST" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PUT')
            @include('seller._form', ['product' => $product])
            <div class="flex justify-end gap-3 pt-2">
                <a href="{{ route('seller.dashboard') }}" class="px-5 py-3 rounded-xl border border-slate-300 text-slate-700 text-sm font-bold">Cancel</a>
                <button type="submit" class="px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-extrabold shadow-sm">Save Changes</button>
            </div>
        </form>
    </div>
</div>
@endsection
