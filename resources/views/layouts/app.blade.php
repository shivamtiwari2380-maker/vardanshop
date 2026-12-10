@php
    $siteName = 'VardanShop';
    $siteTagline = \App\Models\SiteSetting::getValue('site_tagline', 'Trusted Online Shopping for Fashion, Electronics & Wholesale');
    $metaTitle = $seo['title'] ?? \App\Models\SiteSetting::getValue('default_meta_title', 'VardanShop - Online Shopping for Fashion, Electronics & More');
    $metaDescription = $seo['description'] ?? \App\Models\SiteSetting::getValue('default_meta_description', $siteTagline);
    $metaKeywords = $seo['keywords'] ?? \App\Models\SiteSetting::getValue('default_meta_keywords', 'VardanShop, online shopping, fashion, electronics');
    $metaCanonical = $seo['canonical'] ?? url()->current();
    $metaRobots = $seo['robots'] ?? 'index,follow';
    $metaImage = $seo['image'] ?? asset('images/vardanN.png');
    $metaType = $seo['type'] ?? 'website';

    $wishlistCount = \App\Support\WishlistManager::count(request());
    $cartCount = \App\Support\CartManager::totalQuantity(request());
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="{{ asset('images/vardanN.png') }}">

    {{-- SEO Meta Tags --}}
    <title>{{ $metaTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    <meta name="keywords" content="{{ $metaKeywords }}">
    <meta name="robots" content="{{ $metaRobots }}">
    <link rel="canonical" href="{{ $metaCanonical }}">

    {{-- Open Graph & Twitter Meta Tags --}}
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{{ $metaTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:type" content="{{ $metaType }}">
    <meta property="og:url" content="{{ $metaCanonical }}">
    <meta property="og:image" content="{{ $metaImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $metaTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    <meta name="twitter:image" content="{{ $metaImage }}">

    @stack('structured_data')

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="bg-[#FDF7F9] text-slate-800 antialiased min-h-screen flex flex-col overflow-x-hidden">

    {{-- Topbar: Navy Blue --}}
    <div class="bg-[#7A003C] text-white text-xs py-2 px-4">
        <div class="max-w-7xl mx-auto flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-3">
                <span class="inline-flex items-center gap-1.5 text-pink-300 font-semibold">
                    <i class="fa-solid fa-shield-halved"></i>
                    Original Brands &amp; Authorized Sellers
                </span>
                <span class="hidden sm:inline text-slate-400">|</span>
                <span class="hidden sm:inline text-slate-200">Fast Delivery &amp; Secure Payment | Reliable Product</span>
            </div>
            <div class="flex items-center gap-4">
                @auth
                    @if(auth()->user()->isAdmin())
                        <a href="{{ route('admin.dashboard') }}" class="text-pink-300 hover:text-white font-semibold">
                            <i class="fa-solid fa-sliders mr-1"></i>Admin Panel
                        </a>
                    @endif
                    @if(auth()->user()->isSeller())
                        <a href="{{ route('seller.listings.create') }}" class="text-emerald-300 hover:text-white font-semibold">
                            <i class="fa-solid fa-plus mr-1"></i>Add Product
                        </a>
                    @endif
                @endauth
            </div>
        </div>
    </div>

    {{-- Navbar: White --}}
    <header class="bg-white border-b border-gray-200 sticky top-0 z-40 shadow-sm w-full">
        <div class="max-w-7xl mx-auto px-2.5 sm:px-6 lg:px-8 py-2.5 flex items-center justify-between gap-2 sm:gap-4">
            {{-- Brand Logo + VardanShop --}}
            <a href="{{ route('home') }}" class="flex items-center gap-2 shrink-0 min-w-0">
                <img src="{{ asset('images/vardanN.png') }}" alt="VardanShop Logo" class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl object-contain bg-white border border-gray-100 shadow-sm shrink-0">
                <div class="min-w-0">
                    <span class="font-extrabold text-base sm:text-xl text-[#7A003C] tracking-tight block leading-none truncate">{{ $siteName }}</span>
                    <span class="text-[11px] text-pink-600 font-semibold hidden md:block">Smart Shopping Hub</span>
                </div>
            </a>

            {{-- Search Bar (Desktop) --}}
            <form action="{{ route('catalog.index') }}" method="GET" class="hidden md:flex flex-1 max-w-md lg:max-w-lg mx-2 lg:mx-4 min-w-0">
                <div class="relative w-full">
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Search kurtis, shirts, electronics, brands..." class="w-full pl-4 pr-14 py-2 text-sm rounded-xl border border-gray-300 focus:border-pink-500 focus:ring-2 focus:ring-pink-200 outline-none">
                    <button type="submit" class="absolute right-1 top-1 bottom-1 px-3.5 bg-[#7A003C] hover:bg-pink-500 text-white text-xs font-bold rounded-lg transition">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </button>
                </div>
            </form>

            {{-- Nav Actions: Wishlist, Cart (count above icon), Account (icon + text below), Logout --}}
            <nav class="flex items-center gap-2.5 sm:gap-4 shrink-0">
                {{-- Wishlist --}}
                <a href="{{ route('wishlist.index') }}" class="flex flex-col items-center text-slate-700 hover:text-pink-600 transition relative px-1">
                    <div class="relative">
                        <i class="fa-regular fa-heart text-base sm:text-xl"></i>
                        <span id="navbar-wishlist-count" class="absolute -top-2 -right-2 min-w-[16px] h-[16px] px-1 text-[9px] font-bold rounded-full bg-rose-500 text-white flex items-center justify-center">{{ $wishlistCount }}</span>
                    </div>
                    <span class="text-[10px] font-semibold mt-0.5">Wishlist</span>
                </a>

                {{-- Cart Icon with Count Just Above --}}
                <a href="{{ route('cart.index') }}" class="flex flex-col items-center text-slate-700 hover:text-pink-600 transition relative px-1">
                    <div class="relative">
                        <span id="navbar-cart-count" class="absolute -top-2 left-1/2 -translate-x-1/2 min-w-[16px] h-[16px] px-1 text-[9px] font-bold rounded-full bg-[#7A003C] text-white flex items-center justify-center shadow-sm">{{ $cartCount }}</span>
                        <i class="fa-solid fa-cart-shopping text-base sm:text-xl text-[#7A003C] mt-1"></i>
                    </div>
                    <span class="text-[10px] font-semibold">Cart</span>
                </a>

                {{-- Account Icon (Font Awesome) with "Account" Dropdown (My Profile, Orders, Address, Logout) --}}
                @auth
                    <div class="relative" id="account-dropdown-wrapper">
                        <button type="button" onclick="toggleAccountMenu(event)"
                                class="flex flex-col items-center text-[#7A003C] hover:text-pink-600 transition px-1 focus:outline-none"
                                title="{{ auth()->user()->name }}">
                            <i class="fa-solid fa-circle-user text-base sm:text-xl"></i>
                            <span class="text-[10px] font-bold mt-0.5 inline-flex items-center gap-0.5">
                                Account <i class="fa-solid fa-caret-down text-[9px]"></i>
                            </span>
                        </button>

                        <div id="account-dropdown-menu"
                             class="hidden absolute right-0 top-full mt-2 w-56 bg-white rounded-2xl border border-gray-200 shadow-xl py-2 z-50 text-left">
                            <div class="px-4 py-2.5 border-b border-gray-100">
                                <p class="text-xs font-extrabold text-[#7A003C] truncate">{{ auth()->user()->name }}</p>
                                <p class="text-[10px] text-slate-500 uppercase font-semibold">{{ auth()->user()->role }}</p>
                            </div>

                            <a href="{{ route('seller.dashboard', ['tab' => 'profile']) }}"
                               class="flex items-center gap-2.5 px-4 py-2 text-xs font-bold text-slate-700 hover:bg-pink-50 hover:text-pink-600 transition">
                                <i class="fa-regular fa-id-badge w-4 text-[#7A003C]"></i> My Profile
                            </a>
                            <a href="{{ route('seller.dashboard', ['tab' => 'orders']) }}"
                               class="flex items-center gap-2.5 px-4 py-2 text-xs font-bold text-slate-700 hover:bg-pink-50 hover:text-pink-600 transition">
                                <i class="fa-solid fa-box-open w-4 text-[#7A003C]"></i> My Orders
                            </a>
                            <a href="{{ route('seller.dashboard', ['tab' => 'address']) }}"
                               class="flex items-center gap-2.5 px-4 py-2 text-xs font-bold text-slate-700 hover:bg-pink-50 hover:text-pink-600 transition">
                                <i class="fa-solid fa-location-dot w-4 text-[#7A003C]"></i> Address
                            </a>

                            @if(auth()->user()->isSeller())
                                <div class="border-t border-gray-100 my-1"></div>
                                <a href="{{ route('seller.dashboard', ['tab' => 'products']) }}"
                                   class="flex items-center gap-2.5 px-4 py-2 text-xs font-bold text-emerald-700 hover:bg-emerald-50 transition">
                                    <i class="fa-solid fa-store w-4"></i> Seller Dashboard
                                </a>
                            @endif
                            @if(auth()->user()->isAdmin())
                                <a href="{{ route('admin.dashboard') }}"
                                   class="flex items-center gap-2.5 px-4 py-2 text-xs font-bold text-pink-700 hover:bg-pink-50 transition">
                                    <i class="fa-solid fa-sliders w-4"></i> Super Admin Panel
                                </a>
                            @endif

                            <div class="border-t border-gray-100 mt-1 pt-1">
                                <form action="{{ route('logout') }}" method="POST">
                                    @csrf
                                    <button type="submit"
                                            class="w-full flex items-center gap-2.5 px-4 py-2 text-xs font-bold text-rose-600 hover:bg-rose-50 transition text-left">
                                        <i class="fa-solid fa-right-from-bracket w-4"></i> Logout
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="flex flex-col items-center text-[#7A003C] hover:text-pink-600 transition px-1">
                        <i class="fa-regular fa-user text-base sm:text-xl"></i>
                        <span class="text-[10px] font-bold mt-0.5">Account</span>
                    </a>
                @endauth
            </nav>
        </div>

        {{-- Search Bar (Mobile) --}}
        <div class="md:hidden px-3 pb-2.5">
            <form action="{{ route('catalog.index') }}" method="GET" class="relative w-full">
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Search products, brands..." class="w-full pl-3.5 pr-16 py-2 text-xs rounded-xl border border-gray-300 focus:border-pink-500 outline-none">
                <button type="submit" class="absolute right-1 top-1 bottom-1 px-3 bg-[#7A003C] hover:bg-pink-500 text-white text-xs font-bold rounded-lg transition">Go</button>
            </form>
        </div>
    </header>

    {{-- Flash Alerts --}}
    <div class="max-w-7xl mx-auto w-full px-3 sm:px-6 lg:px-8 mt-3 space-y-2">
        @if(session('success'))
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 text-sm font-medium">
                <i class="fa-solid fa-circle-check mr-1.5"></i>{{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="rounded-xl bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 text-sm font-medium">
                <i class="fa-solid fa-circle-exclamation mr-1.5"></i>{{ session('error') }}
            </div>
        @endif
        @if($errors->any())
            <div class="rounded-xl bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 text-sm">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    {{-- Main Content --}}
    <main class="flex-1">
        @yield('content')
    </main>

    {{-- Footer --}}
    <footer class="bg-[#7A003C] text-slate-200 mt-14 border-t border-pink-900">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-8">
            <div class="sm:col-span-2 lg:col-span-4">
                <div class="flex items-center gap-2.5 mb-3">
                    <img src="{{ asset('images/vardanN.png') }}" alt="VardanShop" class="w-9 h-9 rounded-lg bg-white p-0.5 object-contain">
                    <span class="text-white font-extrabold text-lg">{{ $siteName }}</span>
                </div>
                <p class="text-sm text-slate-300 max-w-sm">{{ $siteTagline }}. Shop directly from verified brands and authorized sellers with secure Razorpay checkout.</p>
                <div class="flex items-center gap-5 mt-4">
                    <a href="https://wa.me/919004061164" class="text-3xl hover:text-pink-300 transition"><i class="fa-brands fa-whatsapp"></i></a>
                    <a href="tel:919004061164" class="text-2xl hover:text-pink-300 transition"><i class="fa-solid fa-phone"></i></a>
                    <a href="mailto:vardanfintech@gmail.com" class="text-2xl hover:text-pink-300 transition"><i class="fa-regular fa-envelope"></i></a>
                </div>
            </div>
            <div class="lg:col-span-2">
                <h4 class="text-white font-bold text-sm mb-3">Quick Links</h4>
                <ul class="space-y-2 text-sm text-slate-300">
                    <li><a href="{{ route('home') }}" class="hover:text-pink-400 transition">Home</a></li>
                    <li><a href="{{ route('cart.index') }}" class="hover:text-pink-400 transition">Shopping Cart</a></li>
                    <li><a href="{{ route('wishlist.index') }}" class="hover:text-pink-400 transition">My Wishlist</a></li>
                    @auth
                        <li><a href="{{ route('seller.dashboard') }}" class="hover:text-pink-400 transition">My Account</a></li>
                    @else
                        <li><a href="{{ route('login') }}" class="hover:text-pink-400 transition">Login / Register</a></li>
                    @endauth
                    <li><a href="{{ route('seller.register') }}" class="text-pink-300 hover:text-white font-semibold transition"><i class="fa-solid fa-store"></i> Become a Seller</a></li>
                </ul>
            </div>
            <div class="lg:col-span-3">
                <h4 class="text-white font-bold text-sm mb-3">Support</h4>
                <ul class="space-y-2 text-sm text-slate-300">
                    <li>Email: {{ \App\Models\SiteSetting::getValue('contact_email', 'vardanfintech@gmail.com') }}</li>
                    <li>Phone: {{ \App\Models\SiteSetting::getValue('contact_phone', '+91') }}</li>
                    @auth
                        @if(auth()->user()->isAdmin())
                            <li><a href="{{ route('admin.dashboard') }}" class="text-pink-300 hover:text-pink-200 font-semibold">Admin Control Panel</a></li>
                        @endif
                    @endauth
                </ul>
            </div>
            <div class="lg:col-span-3">
                <h4 class="text-white font-bold text-sm mb-3">Office Address</h4>
                <p class="text-sm text-slate-300 leading-relaxed">
                    <i class="fa-solid fa-location-dot text-pink-300 mr-1.5"></i>219 B, Rajasthan Technical Centre, Patanwala Compound, Opposite Shreyash Cinema, Ghatkopar West, Mumbai 400086
                </p>
            </div>
        </div>
        <div class="border-t border-white/10 py-4 text-center text-xs text-slate-300">
            &copy; {{ date('Y') }} {{ $siteName }}. All rights reserved.
        </div>
    </footer>
    <script>
        function toggleAccountMenu(event) {
            event.stopPropagation();
            const menu = document.getElementById('account-dropdown-menu');
            if (menu) menu.classList.toggle('hidden');
        }

        document.addEventListener('click', function (e) {
            const wrapper = document.getElementById('account-dropdown-wrapper');
            const menu = document.getElementById('account-dropdown-menu');
            if (wrapper && menu && !wrapper.contains(e.target)) {
                menu.classList.add('hidden');
            }
        });

        function getCsrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        }

        async function toggleWishlist(slug, btn) {
            try {
                const res = await fetch(`/wishlist/toggle/${slug}`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': getCsrfToken(),
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                if (!res.ok) return;
                const data = await res.json();
                const badge = document.getElementById('navbar-wishlist-count');
                if (badge && typeof data.count !== 'undefined') badge.textContent = data.count;
                const icon = btn.querySelector('i');
                if (data.wishlisted) {
                    btn.classList.add('text-rose-600', 'border-rose-300', 'bg-rose-50');
                    btn.classList.remove('text-slate-500', 'border-gray-200', 'bg-white');
                    if (icon) { icon.classList.remove('fa-regular'); icon.classList.add('fa-solid'); }
                } else {
                    btn.classList.remove('text-rose-600', 'border-rose-300', 'bg-rose-50');
                    btn.classList.add('text-slate-500', 'border-gray-200', 'bg-white');
                    if (icon) { icon.classList.remove('fa-solid'); icon.classList.add('fa-regular'); }
                }
            } catch (e) { console.error(e); }
        }

        function changeCardQty(btn, delta, unitPrice, oldUnitPrice) {
            const card = btn.closest('.vs-product-card');
            if (!card) return;
            const qtyEl = card.querySelector('.vs-qty-value');
            const inputEl = card.querySelector('.vs-qty-input');
            const priceEl = card.querySelector('.vs-price-display');
            const oldPriceEl = card.querySelector('.vs-old-price-display');
            const buyLink = card.querySelector('.vs-buy-link');

            let qty = parseInt(qtyEl.textContent || '1', 10) + delta;
            if (qty < 1) qty = 1;
            if (qty > 99) qty = 99;

            qtyEl.textContent = qty;
            if (inputEl) inputEl.value = qty;

            if (priceEl && unitPrice > 0) {
                priceEl.textContent = '₹' + Math.round(unitPrice * qty).toLocaleString('en-IN');
            }
            if (oldPriceEl && oldUnitPrice > 0) {
                oldPriceEl.textContent = '₹' + Math.round(oldUnitPrice * qty).toLocaleString('en-IN');
            }
            if (buyLink) {
                const baseHref = buyLink.getAttribute('data-base-href');
                buyLink.setAttribute('href', baseHref + '?qty=' + qty);
            }
        }

        async function addToCartFromCard(form, event) {
            event.preventDefault();
            const submitBtn = form.querySelector('button[type="submit"]');
            const origHtml = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';

            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': getCsrfToken(),
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: new FormData(form)
                });
                const data = await res.json();
                if (res.ok) {
                    const badge = document.getElementById('navbar-cart-count');
                    if (badge && typeof data.cart_count !== 'undefined') badge.textContent = data.cart_count;
                    submitBtn.innerHTML = '<i class="fa-solid fa-check mr-1"></i>Added';
                    setTimeout(() => { submitBtn.innerHTML = origHtml; submitBtn.disabled = false; }, 1200);
                } else {
                    alert(data.message || 'Unable to add to cart.');
                    submitBtn.innerHTML = origHtml;
                    submitBtn.disabled = false;
                }
            } catch (e) {
                form.submit();
            }
        }
    </script>
    @stack('scripts')
</body>
</html>
