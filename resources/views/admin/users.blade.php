@extends('admin.layout')

@section('admin_content')
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    {{-- Create Wholesaler / User (Super Admin Only) --}}
    <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm h-fit">
        <span class="inline-block px-2 py-0.5 rounded bg-pink-50 text-pink-700 text-[10px] font-bold uppercase mb-1">Super Admin Only</span>
        <h2 class="font-bold text-slate-900 mb-1">Create Wholesaler / User</h2>
        <p class="text-[11px] text-slate-500 mb-4">Only Super Admin can create Wholesaler accounts. Wholesalers cannot self-register or log in from the public login page.</p>

        <form action="{{ route('admin.users.store') }}" method="POST" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="font-bold text-slate-700 block mb-1">Account Role *</label>
                <select name="role" required class="w-full px-3 py-2 rounded-xl border border-slate-300 font-bold text-pink-700">
                    <option value="seller">Wholesaler (Managed by Super Admin)</option>
                    <option value="consumer">User (Customer / Buyer)</option>
                    <option value="admin">Super Admin</option>
                </select>
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Full Name *</label>
                <input type="text" name="name" required placeholder="e.g. Suresh Garments" class="w-full px-3 py-2 rounded-xl border border-slate-300">
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Email *</label>
                <input type="email" name="email" required placeholder="wholesaler@example.com" class="w-full px-3 py-2 rounded-xl border border-slate-300">
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Phone *</label>
                <input type="text" name="phone" required placeholder="+91-98XXXXXXXX" class="w-full px-3 py-2 rounded-xl border border-slate-300">
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Company / Shop</label>
                    <input type="text" name="company_name" value="{{ old('company_name') }}" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">GST Number</label>
                    <input type="text" name="gst_number" value="{{ old('gst_number') }}" placeholder="Optional for Buyer" class="w-full px-3 py-2 rounded-xl border border-slate-300 uppercase">
                </div>
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Full Return / Street Address</label>
                <input type="text" name="address" value="{{ old('address') }}" placeholder="Shop / Building, Street, Area" class="w-full px-3 py-2 rounded-xl border border-slate-300">
            </div>
            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label class="font-bold text-slate-700 block mb-1">City</label>
                    <input type="text" name="city" value="{{ old('city') }}" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">District</label>
                    <input type="text" name="district" value="{{ old('district') }}" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Pincode</label>
                    <input type="text" name="pincode" value="{{ old('pincode') }}" maxlength="10" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                </div>
            </div>
            <div>
                <label class="font-bold text-slate-700 block mb-1">Password (min 8 chars) *</label>
                <input type="password" name="password" required class="w-full px-3 py-2 rounded-xl border border-slate-300">
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm">Create Account</button>
        </form>
    </div>

    {{-- Users & Wholesalers Table --}}
    <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100">
            <h2 class="font-bold text-slate-900">All Users &amp; Wholesalers ({{ $users->total() }})</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-3">User / Wholesaler</th>
                        <th class="px-4 py-3">Company / City</th>
                        <th class="px-4 py-3">Activity</th>
                        <th class="px-4 py-3 text-right">Role &amp; Access</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($users as $u)
                        <tr>
                            <td class="px-4 py-3">
                                <strong class="text-slate-900">{{ $u->name }}</strong>
                                <span class="block text-slate-500">{{ $u->email }} &bull; {{ $u->phone }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $u->company_name ?: '-' }} ({{ $u->city ?: '-' }})</td>
                            <td class="px-4 py-3 text-slate-600">{{ $u->products_count }} listings &bull; {{ $u->info_unlocks_count }} unlocks &bull; {{ $u->orders_count }} orders</td>
                            <td class="px-4 py-3 text-right">
                                <form action="{{ route('admin.users.update', $u) }}" method="POST" class="inline-flex items-center gap-2">
                                    @csrf
                                    @method('PUT')
                                    <select name="role" class="px-2 py-1 rounded-lg border border-slate-300">
                                        <option value="consumer" @selected($u->role === 'consumer')>User</option>
                                        <option value="seller" @selected($u->role === 'seller')>Wholesaler</option>
                                        <option value="admin" @selected($u->role === 'admin')>Super Admin</option>
                                    </select>
                                    <label class="inline-flex items-center gap-1">
                                        <input type="checkbox" name="is_active" value="1" @checked($u->is_active)> Active
                                    </label>
                                    <button type="submit" class="px-3 py-1 rounded-lg bg-pink-600 text-white font-bold">Update</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="p-4">{{ $users->links() }}</div>
    </div>
</div>
@endsection
