@extends('layouts.app')

@section('content')
@php
    $p = $order->product;
    $seller = $p?->user;
    $gst = $order->gstBreakdown();
    $sellerAddress = $p?->exact_address ?: trim(($seller?->address ?? '') . ', ' . ($seller?->city ?? '') . ($seller?->pincode ? ' - ' . $seller->pincode : ''), ', ');
    $sellerAddress = $sellerAddress ?: 'Verified Seller Warehouse, India';
    $gatewayPayId = $order->gateway_payment_id ?: ($order->payments->where('status', 'success')->first()?->razorpay_payment_id);

    $qrSummaryText = implode("\n", [
        'VARDANSHOP TAX INVOICE',
        'Invoice: INV-' . $order->order_number,
        'Order No: ' . $order->order_number,
        'Order Date: ' . ($order->created_at?->format('d M Y, h:i A') ?? ''),
        'Delivered Date: ' . (($order->delivered_at ?? $order->updated_at)?->format('d M Y, h:i A') ?? ''),
        'Product: ' . ($p?->title ?? 'Product')
            . ($order->selected_size ? ' (Size: ' . strtoupper($order->selected_size) . ')' : '')
            . ($order->selected_color ? ' (Color: ' . $order->selected_color . ')' : ''),
        'Qty: ' . $order->quantity,
        'Taxable Price: Rs. ' . number_format($gst['taxable'], 2),
        'GST (' . $gst['rate'] . '%): Rs. ' . number_format($gst['total_gst'], 2),
        'Total Paid: Rs. ' . number_format($gst['grand_total'], 2),
        'Payment: ' . strtoupper($order->payment_method) . ' (' . strtoupper($order->payment_status) . ')' . ($gatewayPayId ? ' | ID: ' . $gatewayPayId : ''),
        'Buyer: ' . $order->buyer_name . ' (' . $order->buyer_phone . ')',
        'Delivery Addr: ' . $order->shipping_address,
        'Seller / Return Addr (If Undelivered): ' . ($p?->displayCompanyName() ?? 'Seller') . ' - ' . $sellerAddress . ($seller?->gst_number ? ' | GSTIN: ' . $seller->gst_number : ''),
    ]);
@endphp

<div class="max-w-3xl mx-auto px-3 sm:px-6 lg:px-8 py-8">
    @if(!$order->isDelivered())
        {{-- RECEIPT LOCKED UNTIL DELIVERED: Show Flipkart-Style Order Tracking --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8 space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-4">
                <div>
                    <span class="text-xs font-bold uppercase tracking-wider text-pink-600">Order Tracking</span>
                    <h1 class="text-2xl font-extrabold text-[#7A003C]">{{ $order->order_number }}</h1>
                    <p class="text-xs text-slate-500 mt-0.5">Order Date: <strong>{{ $order->created_at?->format('d M Y, h:i A') }}</strong></p>
                </div>
                <span class="px-3.5 py-1.5 rounded-full text-xs font-bold uppercase {{ $order->order_status === 'cancelled' ? 'bg-rose-100 text-rose-700' : 'bg-pink-100 text-[#7A003C]' }}">
                    {{ $order->statusLabel() }}
                </span>
            </div>

            <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs sm:text-sm font-semibold">
                <i class="fa-solid fa-lock mr-1.5"></i>
                Tax Invoice / QR Receipt will be available only after your order is marked <strong>Delivered</strong> by the seller.
            </div>

            {{-- Progress Steps --}}
            @if($order->order_status !== 'cancelled')
                @php
                    $stageIdx = match($order->order_status) {
                        'confirmed' => 2,
                        'dispatched' => 3,
                        'delivered', 'completed' => 4,
                        default => 1,
                    };
                @endphp
                <div class="grid grid-cols-4 gap-2 text-center text-[11px] font-bold">
                    @foreach([1 => 'Confirmed', 2 => 'Order Placed' , 3 => 'Shipped', 4 => 'Delivered'] as $idx => $label)
                        <div class="p-2.5 rounded-xl border {{ $stageIdx >= $idx ? 'bg-[#7A003C] text-white border-[#7A003C]' : 'bg-gray-50 text-slate-400 border-gray-200' }}">
                            {{ $idx }}. {{ $label }}
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="space-y-2.5 text-sm border-t border-gray-100 pt-4">
                <div class="flex justify-between">
                    <span class="text-slate-500">Product</span>
                    <strong class="text-slate-900 text-right">{{ $p?->title }}</strong>
                </div>
                @if($order->selected_size)
                    <div class="flex justify-between">
                        <span class="text-slate-500">Selected Size</span>
                        <strong class="uppercase">{{ $order->selected_size }}</strong>
                    </div>
                @endif
                @if($order->selected_color)
                    <div class="flex justify-between">
                        <span class="text-slate-500">Selected Color</span>
                        <strong>{{ $order->selected_color }}</strong>
                    </div>
                @endif
                <div class="flex justify-between">
                    <span class="text-slate-500">Quantity</span>
                    <strong>{{ $order->quantity }}</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Total Amount</span>
                    <strong class="text-[#7A003C]">&#8377;{{ number_format((float) $order->total_amount, 2) }}</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Payment</span>
                    <strong class="uppercase">{{ $order->payment_method }} ({{ $order->payment_status }})</strong>
                </div>
            </div>

            <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 text-xs space-y-1.5">
                <p><strong>Delivery Address ({{ strtoupper($order->address_type ?? 'HOME') }}):</strong> {{ $order->buyer_name }} ({{ $order->buyer_phone }}) &bull; {{ $order->shipping_address }}, {{ $order->city }}</p>
                <p class="text-slate-600"><strong>Return to Origin (If Undelivered):</strong> {{ $p?->displayCompanyName() }} &mdash; {{ $sellerAddress }}</p>
            </div>

            <div class="flex flex-wrap gap-3">
                <a href="{{ route('seller.dashboard', ['tab' => 'orders']) }}" class="px-4 py-2.5 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white text-xs font-bold">My Orders</a>
                @if($p)
                    <a href="{{ route('products.show', $p) }}" class="px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-slate-800 text-xs font-bold">Back to Product</a>
                @endif
            </div>
        </div>
    @else
        {{-- DELIVERED: FULL FLIPKART-STYLE TAX INVOICE / RECEIPT WITH QR CODE & SELLER RETURN ADDRESS --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8 space-y-6">
            {{-- Top Invoice Header + QR Code --}}
            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 border-b border-gray-200 pb-5">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <img src="{{ asset('images/vardanN.png') }}" alt="VardanShop" class="w-8 h-8 rounded-lg object-contain border border-gray-200">
                        <span class="text-lg font-extrabold text-[#7A003C]">VardanShop Tax Invoice</span>
                    </div>
                    <p class="text-xs text-slate-600">Invoice No: <strong class="text-slate-900">INV-{{ $order->order_number }}</strong></p>
                    <p class="text-xs text-slate-600">Order No: <strong class="text-slate-900">{{ $order->order_number }}</strong></p>
                    <p class="text-xs text-slate-600">Order Date: <strong class="text-slate-900">{{ $order->created_at?->format('d M Y, h:i A') }}</strong></p>
                    <p class="text-xs text-emerald-700 font-bold">Delivered Date: {{ ($order->delivered_at ?? $order->updated_at)?->format('d M Y, h:i A') }}</p>
                </div>

                {{-- Scannable QR Code Containing Full Receipt Details --}}
                <div class="flex flex-col items-center p-3 rounded-xl bg-gray-50 border border-gray-200 shrink-0">
                    <div id="invoice-qr-box" class="bg-white p-1.5 rounded-lg border border-gray-200"></div>
                    <span class="text-[10px] font-bold text-[#7A003C] mt-1.5">Scan QR for Invoice Details</span>
                </div>
            </div>

            {{-- Seller Return Address & Buyer Delivery Address --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                <div class="p-4 rounded-xl bg-pink-50/50 border border-pink-200 space-y-1">
                    <span class="font-extrabold uppercase text-[#7A003C] block">Sold By &amp; Return Address (If Undelivered)</span>
                    <strong class="text-slate-900 text-sm block">{{ $p?->displayCompanyName() }}</strong>
                    @if($seller?->gst_number)
                        <span class="font-bold text-slate-800 block">GSTIN: {{ $seller->gst_number }}</span>
                    @endif
                    <p class="text-slate-700 leading-relaxed">{{ $sellerAddress }}</p>
                    @if($seller?->phone)
                        <span class="text-slate-600 block">Seller Phone: {{ $seller->phone }}</span>
                    @endif
                </div>

                <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 space-y-1">
                    <span class="font-extrabold uppercase text-[#7A003C] block">Billing &amp; Shipping Address ({{ strtoupper($order->address_type ?? 'HOME') }})</span>
                    <strong class="text-slate-900 text-sm block">{{ $order->buyer_name }}</strong>
                    <span class="text-slate-700 block">Mobile: {{ $order->buyer_phone }}</span>
                    @if($order->buyer_email)
                        <span class="text-slate-600 block">{{ $order->buyer_email }}</span>
                    @endif
                    <p class="text-slate-700 leading-relaxed">{{ $order->shipping_address }}, {{ $order->city }}</p>
                </div>
            </div>

            {{-- Item, Quantity, GST & Price Breakdown Table --}}
            <div class="overflow-x-auto border border-gray-200 rounded-xl">
                <table class="w-full text-xs text-left">
                    <thead class="bg-[#7A003C] text-white uppercase">
                        <tr>
                            <th class="px-4 py-3">Order Item Name</th>
                            <th class="px-3 py-3 text-center">Qty</th>
                            <th class="px-3 py-3 text-right">Taxable Value</th>
                            <th class="px-3 py-3 text-right">CGST (2.5%)</th>
                            <th class="px-3 py-3 text-right">SGST (2.5%)</th>
                            <th class="px-4 py-3 text-right">Total Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="border-b border-gray-100">
                            <td class="px-4 py-3">
                                <strong class="text-slate-900">{{ $p?->title }}</strong>
                                @if($order->selected_size)
                                    <span class="block text-[11px] text-pink-600 font-bold uppercase">Size: {{ $order->selected_size }}</span>
                                @endif
                                @if($order->selected_color)
                                    <span class="block text-[11px] text-slate-600 font-bold">Color: {{ $order->selected_color }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center font-bold">{{ $order->quantity }}</td>
                            <td class="px-3 py-3 text-right">&#8377;{{ number_format($gst['taxable'], 2) }}</td>
                            <td class="px-3 py-3 text-right">&#8377;{{ number_format($gst['cgst'], 2) }}</td>
                            <td class="px-3 py-3 text-right">&#8377;{{ number_format($gst['sgst'], 2) }}</td>
                            <td class="px-4 py-3 text-right font-extrabold text-[#7A003C]">&#8377;{{ number_format($gst['grand_total'], 2) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- Payment Summary & Totals --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 space-y-1.5">
                    <span class="font-extrabold uppercase text-[#7A003C] block">Payment Details</span>
                    <div class="flex justify-between">
                        <span class="text-slate-600">Payment Method</span>
                        <strong class="uppercase text-slate-900">{{ $order->payment_method }}</strong>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-600">Payment Status</span>
                        <strong class="uppercase text-emerald-700">{{ $order->payment_status }}</strong>
                    </div>
                    @if($gatewayPayId)
                        <div class="flex justify-between">
                            <span class="text-slate-600">Transaction / Payment ID</span>
                            <strong class="text-slate-900">{{ $gatewayPayId }}</strong>
                        </div>
                    @endif
                </div>

                <div class="p-4 rounded-xl bg-pink-50 border border-pink-200 space-y-1.5">
                    <div class="flex justify-between">
                        <span class="text-slate-600">Taxable Amount</span>
                        <strong>&#8377;{{ number_format($gst['taxable'], 2) }}</strong>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-600">Total GST ({{ $gst['rate'] }}%)</span>
                        <strong>&#8377;{{ number_format($gst['total_gst'], 2) }}</strong>
                    </div>
                    @if((float) $order->discount_amount > 0)
                        <div class="flex justify-between text-emerald-700">
                            <span>Savings / Discount</span>
                            <strong>- &#8377;{{ number_format((float) $order->discount_amount, 2) }}</strong>
                        </div>
                    @endif
                    <div class="flex justify-between text-sm font-extrabold text-[#7A003C] pt-1.5 border-t border-pink-200">
                        <span>Grand Total Paid</span>
                        <span>&#8377;{{ number_format($gst['grand_total'], 2) }}</span>
                    </div>
                </div>
            </div>

            <div class="text-[11px] text-slate-500 border-t border-gray-100 pt-3 flex flex-wrap items-center justify-between gap-2">
                <span>If undelivered, please return to: <strong>{{ $p?->displayCompanyName() }}, {{ $sellerAddress }}</strong></span>
                <span class="font-semibold">Authorized VardanShop E-Invoice</span>
            </div>

            <div class="flex flex-wrap gap-3 pt-1 print:hidden">
                <button type="button" onclick="window.print()" class="px-5 py-2.5 rounded-xl bg-[#7A003C] hover:bg-pink-500 text-white text-xs font-bold transition">
                    <i class="fa-solid fa-print mr-1.5"></i>Print / Download Receipt
                </button>
                @if($p)
                    <a href="{{ route('products.show', $p) }}" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold">Back to Product</a>
                @endif
                <a href="{{ route('catalog.index') }}" class="px-4 py-2.5 rounded-xl bg-pink-600 hover:bg-pink-700 text-white text-xs font-bold">Continue Shopping</a>
            </div>
        </div>
    @endif
</div>
@endsection

@if($order->isDelivered())
@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    (function () {
        const box = document.getElementById('invoice-qr-box');
        if (!box) return;
        const qrData = @json($qrSummaryText);

        if (typeof QRCode !== 'undefined') {
            new QRCode(box, {
                text: qrData,
                width: 132,
                height: 132,
                colorDark: '#7A003C',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        } else {
            const img = document.createElement('img');
            img.src = 'https://api.qrserver.com/v1/create-qr-code/?size=132x132&data=' + encodeURIComponent(qrData);
            img.alt = 'Invoice QR Code';
            img.width = 132;
            img.height = 132;
            box.appendChild(img);
        }
    })();
</script>
@endpush
@endif
