@extends('admin.layout')

@section('admin_content')
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100">
        <h2 class="font-bold text-slate-900">Purchase Orders (Buy Button)</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-3">Order</th>
                    <th class="px-4 py-3">Buyer</th>
                    <th class="px-4 py-3">Product &amp; Qty</th>
                    <th class="px-4 py-3">Total</th>
                    <th class="px-4 py-3 text-right">Status Control</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($orders as $o)
                    <tr>
                        <td class="px-4 py-3">
                            <strong class="text-slate-900">{{ $o->order_number }}</strong>
                            <span class="block text-slate-500">{{ $o->created_at->format('d M Y') }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <strong>{{ $o->buyer_name }}</strong> ({{ $o->buyer_phone }})<br>
                            <span class="text-slate-500">{{ $o->city }}</span>
                        </td>
                        <td class="px-4 py-3">{{ Str::limit($o->product?->title, 36) }} &times; <strong>{{ $o->quantity }}</strong></td>
                        <td class="px-4 py-3 font-bold">&#8377;{{ number_format((float) $o->total_amount, 2) }}</td>
                        <td class="px-4 py-3 text-right">
                            <form action="{{ route('admin.orders.update', $o) }}" method="POST" class="inline-flex items-center gap-2">
                                @csrf
                                @method('PUT')
                                <span class="px-2 py-1 rounded-lg text-[11px] font-bold uppercase {{ $o->payment_status === 'paid' ? 'bg-emerald-100 text-emerald-800' : (in_array($o->payment_status, ['refunded', 'refund_initiated'], true) ? 'bg-sky-100 text-sky-800' : 'bg-rose-100 text-rose-800') }}">
                                    {{ str_replace('_', ' ', $o->payment_status) }}
                                </span>
                                <select name="order_status" class="px-2 py-1 rounded-lg border border-slate-300">
                                    @foreach(['pending', 'confirmed', 'dispatched', 'delivered', 'completed', 'cancelled'] as $st)
                                        <option value="{{ $st }}" @selected($o->order_status === $st)>{{ ucfirst($st) }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="px-3 py-1 rounded-lg bg-pink-600 text-white font-bold">Save</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No orders placed yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $orders->links() }}</div>
</div>
@endsection
