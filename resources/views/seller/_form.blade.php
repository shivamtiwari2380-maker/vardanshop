@php
    $editing = isset($product);
    $subcategoriesByCat = $categories->mapWithKeys(function ($cat) {
        return [$cat->id => $cat->activeSubcategories->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values()];
    });
    $selectedSizes = old('sizes', $product->sizes ?? ['S', 'M', 'L', 'XL']);
    $presetColors = \App\Models\Product::presetColors();
    $existingColors = isset($product) ? $product->availableColors() : [];
    $selectedColors = old('colors', array_values(array_intersect($existingColors, array_keys($presetColors))));
    $customColorText = old('color', implode(', ', array_diff($existingColors, array_keys($presetColors))));
@endphp

<div class="space-y-6">
    @if(isset($wholesalers) && $wholesalers->isNotEmpty())
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Assign Seller / Company</label>
            <select name="wholesaler_user_id" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                @foreach($wholesalers as $w)
                    <option value="{{ $w->id }}" @selected(old('wholesaler_user_id', $product->user_id ?? auth()->id()) == $w->id)>
                        {{ $w->name }} ({{ $w->role === 'seller' ? 'Seller' : 'Admin' }}){{ $w->company_name ? ' - ' . $w->company_name : '' }}
                    </option>
                @endforeach
            </select>
        </div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Category *</label>
            <select id="category_select" name="category_id" required onchange="syncSubcategories()" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                <option value="">Select Category</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" @selected(old('category_id', $product->category_id ?? '') == $cat->id)>{{ $cat->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Subcategory *</label>
            <select id="subcategory_select" name="subcategory_id" required class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
                <option value="">Select Subcategory</option>
            </select>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="sm:col-span-2">
            <label class="block text-xs font-bold text-slate-700 mb-1">Product Title *</label>
            <input type="text" name="title" value="{{ old('title', $product->title ?? '') }}" required placeholder="e.g. Men's Pure Cotton Casual Shirt" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Company / Brand Name *</label>
            <input type="text" name="company_name" value="{{ old('company_name', $product->company_name ?? auth()->user()->company_name ?? auth()->user()->name) }}" required placeholder="e.g. Vardan Apparels" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">
        </div>
    </div>

    {{-- 4 Separate Directional Product Images: Front, Back, Right, Left --}}
    <div class="bg-pink-50/70 border border-pink-200 rounded-2xl p-4 space-y-3">
        <div>
            <h3 class="text-xs font-extrabold text-[#7A003C]">Upload 4 Product Images (Front, Back, Right, Left)</h3>
            <p class="text-[11px] text-slate-600">Select 4 separate photos for each angle (JPG, PNG, WEBP max 3MB each).</p>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
            <div class="bg-white p-3 rounded-xl border border-gray-200 space-y-2">
                <label class="font-bold text-[#7A003C] block">1. Front Image</label>
                <input type="file" name="image_front" accept="image/jpeg,image/png,image/webp" class="w-full text-[11px]">
            </div>
            <div class="bg-white p-3 rounded-xl border border-gray-200 space-y-2">
                <label class="font-bold text-[#7A003C] block">2. Back Image</label>
                <input type="file" name="image_back" accept="image/jpeg,image/png,image/webp" class="w-full text-[11px]">
            </div>
            <div class="bg-white p-3 rounded-xl border border-gray-200 space-y-2">
                <label class="font-bold text-[#7A003C] block">3. Right Side Image</label>
                <input type="file" name="image_right" accept="image/jpeg,image/png,image/webp" class="w-full text-[11px]">
            </div>
            <div class="bg-white p-3 rounded-xl border border-gray-200 space-y-2">
                <label class="font-bold text-[#7A003C] block">4. Left Side Image</label>
                <input type="file" name="image_left" accept="image/jpeg,image/png,image/webp" class="w-full text-[11px]">
            </div>
        </div>
        @if($editing)
            <div class="flex flex-wrap gap-2 pt-1">
                @foreach($product->allImageUrls() as $idx => $imgUrl)
                    <div class="text-center">
                        <img src="{{ $imgUrl }}" alt="Angle {{ $idx + 1 }}" class="h-16 w-16 rounded-lg border border-gray-200 object-cover">
                        <span class="text-[10px] text-slate-500">{{ ['Front', 'Back', 'Right', 'Left'][$idx] ?? '' }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Clothes Sizes & Specifications --}}
    <div class="bg-white border border-gray-200 rounded-2xl p-4 space-y-4">
        <div>
            <h3 class="text-xs font-extrabold text-[#7A003C]">Clothes / Product Specifications (Sizes, Material, Color, Sleeve/Pattern, Fit)</h3>
            <p class="text-[11px] text-slate-500">Tick available sizes for buyers (e.g. S, M, L, XL, XXL) and fill fabric/pattern details.</p>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Available Sizes (Select all in stock)</label>
            <div class="flex flex-wrap gap-2">
                @foreach(['S', 'M', 'L', 'XL', 'XXL'] as $sz)
                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 bg-gray-50 cursor-pointer text-xs font-bold text-[#7A003C]">
                        <input type="checkbox" name="sizes[]" value="{{ $sz }}" @checked(in_array($sz, $selectedSizes, true)) class="rounded text-[#7A003C]">
                        {{ $sz }}
                    </label>
                @endforeach
            </div>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Available Colors (Select all in stock)</label>
            <div class="flex flex-wrap gap-2">
                @foreach($presetColors as $colorName => $colorHex)
                    <label class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-gray-300 bg-gray-50 hover:border-pink-400 cursor-pointer text-xs font-bold text-slate-800">
                        <input type="checkbox" name="colors[]" value="{{ $colorName }}" @checked(in_array($colorName, $selectedColors, true)) class="rounded text-[#7A003C]">
                        <span class="w-3.5 h-3.5 rounded-full border border-gray-300 shrink-0" style="background-color: {{ $colorHex }};"></span>
                        <span>{{ $colorName }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Material / Fabric</label>
                <input type="text" name="material" value="{{ old('material', $product->material ?? '') }}" placeholder="e.g. 100% Pure Cotton" class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Other / Custom Color</label>
                <input type="text" name="color" value="{{ $customColorText }}" placeholder="e.g. Olive Green, Mustard" class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Sleeve / Pattern</label>
                <input type="text" name="sleeve_pattern" value="{{ old('sleeve_pattern', $product->sleeve_pattern ?? '') }}" placeholder="e.g. Full Sleeve / Solid" class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Fit / Shape</label>
                <input type="text" name="fit_shape" value="{{ old('fit_shape', $product->fit_shape ?? '') }}" placeholder="e.g. Regular Fit / Slim" class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300">
            </div>
        </div>
    </div>

    {{-- Pricing, Discount, Stock (hidden from buyer), Delivery Days & Return Policy --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 gap-3 bg-gray-50 border border-gray-200 rounded-2xl p-4">
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Selling Price (&#8377;) *</label>
            <input type="number" step="0.01" name="price" required value="{{ old('price', $product->price ?? '') }}" placeholder="499" class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Old MRP Price (&#8377;)</label>
            <input type="number" step="0.01" name="old_price" value="{{ old('old_price', $product->old_price ?? '') }}" placeholder="799" class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Stock Qty (Hidden) *</label>
            <input type="number" name="stock_quantity" min="0" required value="{{ old('stock_quantity', $product->stock_quantity ?? 50) }}" class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Delivery Days *</label>
            <input type="number" name="delivery_days" min="1" max="30" required value="{{ old('delivery_days', $product->delivery_days ?? 4) }}" class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Return Policy *</label>
            @php $retDays = (int) old('return_days', $product->return_days ?? 7); @endphp
            <select name="return_days" required class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white font-semibold text-[#7A003C]">
                <option value="0" @selected($retDays === 0)>Not Returnable</option>
                <option value="4" @selected($retDays === 4)>4 Days Return (Min)</option>
                <option value="5" @selected($retDays === 5)>5 Days Return</option>
                <option value="6" @selected($retDays === 6)>6 Days Return</option>
                <option value="7" @selected($retDays === 7)>7 Days Return (Max)</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Status *</label>
            <select name="availability_status" required class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">
                <option value="available" @selected(old('availability_status', $product->availability_status ?? 'available') === 'available')>In Stock</option>
                <option value="limited_stock" @selected(old('availability_status', $product->availability_status ?? '') === 'limited_stock')>Limited Stock</option>
                <option value="out_of_stock" @selected(old('availability_status', $product->availability_status ?? '') === 'out_of_stock')>Out of Stock</option>
            </select>
        </div>
    </div>

    <input type="hidden" name="listing_type" value="{{ old('listing_type', $product->listing_type ?? 'retail') }}">

    <div>
        <label class="block text-xs font-bold text-slate-700 mb-1">Product Description *</label>
        <textarea name="public_summary" rows="3" required placeholder="Full product description (fabric, specs, warranty, size details)..." class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">{{ old('public_summary', $product->public_summary ?? '') }}</textarea>
    </div>

    <div>
        <label class="block text-xs font-bold text-slate-700 mb-1">Product Highlights (One point per line)</label>
        <textarea name="highlights" rows="3" placeholder="100% Pure Cotton&#10;Machine Washable&#10;7-Day Easy Replacement" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-300 outline-none focus:border-pink-500">{{ old('highlights', $product->highlights ?? '') }}</textarea>
    </div>

    {{-- Seller Rating & Review Control --}}
    <div class="bg-gray-50 border border-gray-200 rounded-2xl p-4 grid grid-cols-1 sm:grid-cols-3 gap-4 items-center">
        <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-800 cursor-pointer">
            <input type="checkbox" name="show_reviews" value="1" @checked(old('show_reviews', $product->show_reviews ?? true)) class="rounded text-[#7A003C]">
            Show Ratings &amp; Reviews on Product
        </label>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Display Rating (1.0 - 5.0)</label>
            <input type="number" step="0.1" min="1" max="5" name="rating_avg" value="{{ old('rating_avg', $product->rating_avg ?? 4.3) }}" class="w-full px-3 py-1.5 text-sm rounded-xl border border-gray-300 bg-white">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Seller Notification Email</label>
            <input type="email" name="seller_email" value="{{ old('seller_email', $product->seller_email ?? auth()->user()->email) }}" class="w-full px-3 py-1.5 text-sm rounded-xl border border-gray-300 bg-white">
        </div>
    </div>

    <details class="bg-gray-50 border border-gray-200 rounded-2xl p-4">
        <summary class="text-xs font-bold text-slate-700 cursor-pointer">SEO Meta Tags &amp; Seller Info (Optional)</summary>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3">
            <input type="text" name="seller_contact_name" value="{{ old('seller_contact_name', $product->seller_contact_name ?? auth()->user()->name) }}" placeholder="Contact Name" class="px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">
            <input type="text" name="seller_phone" value="{{ old('seller_phone', $product->seller_phone ?? auth()->user()->phone) }}" placeholder="Contact Phone" class="px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">
            <input type="text" name="city" value="{{ old('city', $product->city ?? auth()->user()->city ?? 'New Delhi') }}" placeholder="City" class="px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">
            <input type="text" name="state" value="{{ old('state', $product->state ?? 'India') }}" placeholder="State" class="px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">
            <input type="text" name="meta_title" value="{{ old('meta_title', $product->meta_title ?? '') }}" placeholder="SEO Meta Title" class="px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">
            <input type="text" name="meta_keywords" value="{{ old('meta_keywords', $product->meta_keywords ?? '') }}" placeholder="SEO Keywords" class="px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">
            <textarea name="meta_description" rows="2" placeholder="SEO Meta Description" class="sm:col-span-2 px-3 py-2 text-sm rounded-xl border border-gray-300 bg-white">{{ old('meta_description', $product->meta_description ?? '') }}</textarea>
        </div>
    </details>
</div>

<script>
    const subMap = @json($subcategoriesByCat);
    const initialSubId = @json((string) old('subcategory_id', $product->subcategory_id ?? ''));

    function syncSubcategories() {
        const catSelect = document.getElementById('category_select');
        const subSelect = document.getElementById('subcategory_select');
        const catId = catSelect.value;
        const list = subMap[catId] || [];

        subSelect.innerHTML = '<option value="">Select Subcategory</option>';
        list.forEach(item => {
            const opt = document.createElement('option');
            opt.value = item.id;
            opt.textContent = item.name;
            if (String(item.id) === String(initialSubId)) {
                opt.selected = true;
            }
            subSelect.appendChild(opt);
        });
    }
    document.addEventListener('DOMContentLoaded', syncSubcategories);
</script>
