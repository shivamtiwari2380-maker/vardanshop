@extends('admin.layout')

@section('admin_content')
<div class="space-y-6">
    {{-- Pending Seller Requests Queue --}}
    @if(isset($pendingSellers) && $pendingSellers->isNotEmpty())
        <div class="bg-white rounded-2xl border-2 border-emerald-400 p-5 shadow-sm space-y-3">
            <h2 class="font-extrabold text-[#7A003C] text-base">
                Pending Seller Requests ({{ $pendingSellers->count() }}) — Approve to Send Confirmation Email &amp; Enable Login
            </h2>
            @foreach($pendingSellers as $ps)
                <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                    <div>
                        <strong class="text-sm text-slate-900">{{ $ps->name }}</strong> &mdash;
                        <span class="font-bold text-[#7A003C]">{{ $ps->company_name }}</span>
                        <span class="block text-slate-700 mt-0.5">
                            GST: <strong>{{ $ps->gst_number ?: 'N/A' }}</strong> &bull;
                            Email: {{ $ps->email }} &bull;
                            Mobile: {{ $ps->phone }}
                            @if($ps->city) &bull; {{ $ps->city }} @endif
                        </span>
                        @if($ps->address || $ps->district || $ps->pincode)
                            <span class="block text-slate-600 mt-0.5">
                                Return Address: {{ collect([$ps->address, $ps->city, $ps->district, $ps->pincode ? 'PIN ' . $ps->pincode : null])->filter()->implode(', ') }}
                            </span>
                        @endif
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <form action="{{ route('admin.wholesalers.approve', $ps) }}" method="POST">
                            @csrf
                            <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold">
                                &#10003; Accept Seller
                            </button>
                        </form>
                        <form action="{{ route('admin.wholesalers.reject', $ps) }}" method="POST" onsubmit="return confirm('Reject this seller request?')">
                            @csrf
                            <button type="submit" class="px-3.5 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold">
                                Reject
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Wholesaler Login Info Box --}}
   

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {{-- Add New Wholesaler Form --}}
        <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm h-fit">
            <span class="inline-block px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold uppercase mb-1">Super Admin Control</span>
            <h2 class="font-bold text-slate-900 mb-1">Add New Wholesaler</h2>
            <form action="{{ route('admin.wholesalers.store') }}" method="POST" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Wholesaler Name *</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g. Ramesh Textiles" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Company / Shop Name *</label>
                    <input type="text" name="company_name" value="{{ old('company_name') }}" required placeholder="e.g. Ramesh Garments Pvt Ltd" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">GST Number (Optional)</label>
                    <input type="text" name="gst_number" value="{{ old('gst_number') }}" placeholder="e.g. 07AABCU9603R1ZM" class="w-full px-3 py-2 rounded-xl border border-slate-300 uppercase">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Phone *</label>
                        <input type="text" name="phone" value="{{ old('phone') }}" required placeholder="+91-98XXXXXXXX" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">City *</label>
                        <input type="text" name="city" value="{{ old('city') }}" required placeholder="Surat / Delhi" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Full Return / Warehouse Address *</label>
                    <textarea name="address" rows="2" required placeholder="Shop / Plot No., Street, Area" class="w-full px-3 py-2 rounded-xl border border-slate-300">{{ old('address') }}</textarea>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">District / State *</label>
                        <input type="text" name="district" value="{{ old('district') }}" required placeholder="e.g. Surat, Gujarat" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Pincode *</label>
                        <input type="text" name="pincode" value="{{ old('pincode') }}" required maxlength="10" placeholder="395002" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Login Email ID *</label>
                    <input type="email" name="email" value="{{ old('email') }}" required placeholder="wholesaler@example.com" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Login Password (min 8 chars) *</label>
                    <input type="text" name="password" required placeholder="e.g. Whole@12345" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm">
                    + Create Wholesaler Account
                </button>
            </form>
        </div>

        {{-- Wholesalers List --}}
        <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="font-bold text-slate-900">All Wholesalers ({{ $wholesalers->total() }})</h2>
                <span class="text-xs text-slate-500">Login URL: <code>/login</code></span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-3">Wholesaler &amp; Login ID</th>
                            <th class="px-4 py-3">Company / City</th>
                            <th class="px-4 py-3">Listings</th>
                            <th class="px-4 py-3 text-right">Reset Password / Access</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($wholesalers as $w)
                            <tr>
                                <td class="px-4 py-3">
                                    <strong class="text-slate-900">{{ $w->name }}</strong>
                                    @if($w->seller_status)
                                        <span class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-bold uppercase {{ $w->seller_status === 'approved' ? 'bg-emerald-100 text-emerald-700' : ($w->seller_status === 'pending' ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700') }}">{{ $w->seller_status }}</span>
                                    @endif
                                    <span class="block text-pink-700 font-semibold">{{ $w->email }}</span>
                                    <span class="text-slate-500">{{ $w->phone }}</span>
                                </td>
                                <td class="px-4 py-3 text-slate-600">
                                    {{ $w->company_name ?: '-' }}
                                    @if($w->gst_number)<span class="block text-[11px] font-semibold text-slate-700">GST: {{ $w->gst_number }}</span>@endif
                                    <span class="block text-slate-500 text-[11px]">{{ collect([$w->address, $w->city, $w->district, $w->pincode])->filter()->implode(', ') ?: '-' }}</span>
                                </td>
                                <td class="px-4 py-3 font-bold text-slate-800">{{ $w->products_count }}</td>
                                <td class="px-4 py-3 text-right">
                                    <form action="{{ route('admin.wholesalers.update', $w) }}" method="POST" class="inline-flex flex-wrap items-center justify-end gap-2">
                                        @csrf
                                        @method('PUT')
                                        <input type="text" name="new_password" placeholder="New password (optional)" class="w-36 px-2 py-1 rounded-lg border border-slate-300">
                                        <label class="inline-flex items-center gap-1">
                                            <input type="checkbox" name="is_active" value="1" @checked($w->is_active)> Active
                                        </label>
                                        <button type="submit" class="px-3 py-1 rounded-lg bg-pink-600 text-white font-bold">Save</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No wholesalers created yet. Use the form on the left to add one.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $wholesalers->links() }}</div>
        </div>
    </div>
</div>
@endsection
