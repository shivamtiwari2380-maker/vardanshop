@extends('admin.layout')

@section('admin_content')
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100">
        <h2 class="font-bold text-slate-900">Information Unlock Payments &amp; Pre-Payment Buyer Details</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-3">Transaction</th>
                    <th class="px-4 py-3">Buyer Submitted Info</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Gateway / Amount</th>
                    <th class="px-4 py-3">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($unlocks as $u)
                    <tr>
                        <td class="px-4 py-3">
                            <strong class="text-slate-900">{{ $u->transaction_ref }}</strong>
                            <span class="block text-slate-500">{{ $u->created_at->format('d M Y, H:i') }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <strong>{{ $u->buyer_name }}</strong> ({{ $u->buyer_phone }})<br>
                            <span class="text-slate-500">{{ $u->buyer_email }} &bull; {{ $u->buyer_city }}</span><br>
                            <span class="text-slate-600 italic">"{{ Str::limit($u->buyer_requirement, 60) }}"</span>
                        </td>
                        <td class="px-4 py-3 font-semibold text-indigo-700">{{ Str::limit($u->product?->title, 40) }}</td>
                        <td class="px-4 py-3">
                            <strong>&#8377;{{ number_format((float) $u->amount, 2) }}</strong>
                            <span class="block text-slate-500 uppercase">{{ $u->gateway }} ({{ $u->payment_method ?: '-' }})</span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-1 rounded-full font-bold uppercase {{ $u->payment_status === 'paid' ? 'bg-emerald-100 text-emerald-800' : ($u->payment_status === 'failed' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                                {{ $u->payment_status }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No unlock transactions recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $unlocks->links() }}</div>
</div>
@endsection
