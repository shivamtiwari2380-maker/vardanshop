@extends('layouts.app')

@section('content')
<div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
    {{-- Progress Steps --}}
    <div class="flex items-center justify-center gap-3 text-xs font-bold mb-8">
        <span class="px-3 py-1.5 rounded-full bg-emerald-100 text-emerald-800">&#10003; 1. Info Submitted</span>
        <span class="text-slate-400">&rarr;</span>
        <span class="px-3 py-1.5 rounded-full bg-indigo-600 text-white">2. Payment Gateway</span>
        <span class="text-slate-400">&rarr;</span>
        <span class="px-3 py-1.5 rounded-full bg-slate-200 text-slate-600">3. Info Unlocked</span>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-md overflow-hidden">
        <div class="bg-slate-900 text-white px-6 py-5 flex items-center justify-between">
            <div>
                <span class="text-xs text-slate-400 uppercase tracking-wider font-semibold">Secure Payment Gateway</span>
                <h1 class="text-xl font-extrabold mt-0.5">Transaction {{ $unlock->transaction_ref }}</h1>
            </div>
            <div class="text-right">
                <span class="text-xs text-slate-400 block">Amount Payable</span>
                <span class="text-2xl font-extrabold text-amber-400">&#8377;{{ number_format((float) $unlock->amount, 2) }}</span>
            </div>
        </div>

        <div class="p-6 space-y-6">
            {{-- Buyer & Listing Recap --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50 rounded-xl p-4 border border-slate-200 text-xs">
                <div>
                    <span class="text-slate-500 block">Unlocking Listing</span>
                    <strong class="text-slate-900 text-sm">{{ $unlock->product->title }}</strong>
                </div>
                <div>
                    <span class="text-slate-500 block">Buyer Details Recorded</span>
                    <strong class="text-slate-900">{{ $unlock->buyer_name }}</strong> ({{ $unlock->buyer_phone }})<br>
                    <span class="text-slate-600">{{ $unlock->buyer_email }}</span>
                </div>
            </div>

            @if($unlock->gateway === 'razorpay' && $razorpayKey)
                <div class="text-center space-y-4 py-4">
                    <p class="text-sm text-slate-600">Click below to pay &#8377;{{ number_format((float) $unlock->amount, 2) }} securely via Razorpay (UPI, Cards, NetBanking).</p>
                    <button id="rzp-button" type="button" class="px-8 py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-sm shadow">
                        Pay &#8377;{{ number_format((float) $unlock->amount, 0) }} with Razorpay
                    </button>
                    <form id="rzp-verify-form" action="{{ route('payments.verify', $unlock->transaction_ref) }}" method="POST" class="hidden">
                        @csrf
                        <input type="hidden" name="razorpay_payment_id" id="razorpay_payment_id">
                        <input type="hidden" name="razorpay_order_id" id="razorpay_order_id">
                        <input type="hidden" name="razorpay_signature" id="razorpay_signature">
                    </form>
                </div>
            @else
                {{-- Built-in Interactive Demo Payment Gateway --}}
                <form action="{{ route('payments.verify', $unlock->transaction_ref) }}" method="POST" class="space-y-5">
                    @csrf
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-sm font-bold text-slate-900">Select Payment Method</label>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">Test / Demo Gateway Active</span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label class="flex items-center gap-2.5 p-3.5 rounded-xl border-2 border-indigo-600 bg-indigo-50/60 cursor-pointer">
                                <input type="radio" name="payment_method" value="upi" checked class="text-indigo-600">
                                <div>
                                    <span class="font-bold text-sm text-slate-900 block">UPI / QR</span>
                                    <span class="text-[11px] text-slate-500">GPay, PhonePe, Paytm</span>
                                </div>
                            </label>
                            <label class="flex items-center gap-2.5 p-3.5 rounded-xl border border-slate-200 hover:border-indigo-400 cursor-pointer">
                                <input type="radio" name="payment_method" value="card" class="text-indigo-600">
                                <div>
                                    <span class="font-bold text-sm text-slate-900 block">Debit / Credit Card</span>
                                    <span class="text-[11px] text-slate-500">Visa, Mastercard, RuPay</span>
                                </div>
                            </label>
                            <label class="flex items-center gap-2.5 p-3.5 rounded-xl border border-slate-200 hover:border-indigo-400 cursor-pointer">
                                <input type="radio" name="payment_method" value="netbanking" class="text-indigo-600">
                                <div>
                                    <span class="font-bold text-sm text-slate-900 block">NetBanking</span>
                                    <span class="text-[11px] text-slate-500">SBI, HDFC, ICICI, Axis</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">UPI ID (Optional in Demo Mode)</label>
                        <input type="text" name="upi_id" value="buyer@okicici" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 focus:border-indigo-500 outline-none">
                    </div>

                    <button type="submit" class="w-full py-4 px-6 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-base shadow-md transition">
                        Pay &#8377;{{ number_format((float) $unlock->amount, 2) }} &amp; Unlock Information Now
                    </button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection

@if($unlock->gateway === 'razorpay' && $razorpayKey)
@push('scripts')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
    document.getElementById('rzp-button')?.addEventListener('click', function () {
        const options = {
            key: @json($razorpayKey),
            amount: {{ (int) round($unlock->amount * 100) }},
            currency: 'INR',
            name: @json(\App\Models\SiteSetting::getValue('site_name', 'InfoBazaar')),
            description: 'Unlock Seller Info: ' + @json($unlock->transaction_ref),
            order_id: @json($unlock->gateway_order_id),
            prefill: {
                name: @json($unlock->buyer_name),
                email: @json($unlock->buyer_email),
                contact: @json($unlock->buyer_phone),
            },
            handler: function (response) {
                document.getElementById('razorpay_payment_id').value = response.razorpay_payment_id;
                document.getElementById('razorpay_order_id').value = response.razorpay_order_id;
                document.getElementById('razorpay_signature').value = response.razorpay_signature;
                document.getElementById('rzp-verify-form').submit();
            }
        };
        const rzp = new Razorpay(options);
        rzp.open();
    });
</script>
@endpush
@endif
