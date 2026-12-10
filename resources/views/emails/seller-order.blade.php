<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; background: #f3f4f6; padding: 24px;">
    <div style="max-width: 520px; margin: 0 auto; background: #ffffff; border-radius: 12px; padding: 24px; border: 1px solid #e5e7eb;">
        <h2 style="color: {{ $eventType === 'cancelled' ? '#dc2626' : '#7A003C' }}; margin-top: 0;">
            {{ $eventType === 'cancelled' ? 'Order Cancelled by Buyer' : 'New Order Placed on VardanShop' }}
        </h2>
        <p style="color: #374151; font-size: 14px;">
            <strong>Order No:</strong> {{ $order->order_number }}<br>
            <strong>Order Date:</strong> {{ ($order->created_at ?? now())->format('d M Y, h:i A') }}<br>
            <strong>Product:</strong> {{ $order->product?->title }}<br>
            @if($order->selected_size)
                <strong>Selected Size:</strong> {{ strtoupper($order->selected_size) }}<br>
            @endif
            @if($order->selected_color || $order->product?->color)
                <strong>Color:</strong> {{ $order->selected_color ?: $order->product?->color }}<br>
            @endif
            <strong>Quantity:</strong> {{ $order->quantity }}<br>
            <strong>Order Total:</strong> ₹{{ number_format((float) $order->total_amount, 2) }}<br>
            <strong>Payment:</strong> {{ strtoupper($order->payment_method) }} ({{ strtoupper($order->payment_status) }})<br>
            <strong>Order Status:</strong> {{ strtoupper($order->statusLabel()) }}
        </p>
        <hr style="border: none; border-top: 1px solid #e5e7eb; margin: 14px 0;">
        <p style="color: #374151; font-size: 13px;">
            <strong>Buyer:</strong> {{ $order->buyer_name }} ({{ $order->buyer_phone }})<br>
            <strong>Address Type:</strong> {{ strtoupper($order->address_type ?? 'HOME') }}<br>
            <strong>Delivery Address:</strong> {{ $order->shipping_address }}, {{ $order->city }} {{ $order->pincode }}
        </p>
        @if($eventType !== 'cancelled')
            <p style="margin-top: 18px;">
                <a href="{{ route('seller.orders.preview', $order->order_number) }}"
                   style="display: inline-block; padding: 11px 20px; background: #7A003C; color: #ffffff; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 13px;">
                    Preview &amp; Confirm Order
                </a>
            </p>
        @endif
    </div>
</body>
</html>
