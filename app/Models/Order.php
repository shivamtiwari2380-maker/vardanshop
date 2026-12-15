<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_number',
        'product_id',
        'user_id',
        'buyer_name',
        'buyer_phone',
        'buyer_email',
        'shipping_address',
        'house_no',
        'road_area',
        'pincode',
        'subdistrict',
        'district',
        'address_type',
        'city',
        'notes',
        'quantity',
        'selected_size',
        'selected_color',
        'unit_price',
        'total_amount',
        'discount_amount',
        'payment_method',
        'payment_status',
        'order_status',
        'delivered_at',
        'gateway_payment_id',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'quantity' => 'integer',
            'delivered_at' => 'datetime',
        ];
    }

    public function isDelivered(): bool
    {
        return in_array($this->order_status, ['delivered', 'completed'], true);
    }

    public function statusLabel(): string
    {
        return match ($this->order_status) {
            'pending' => 'Order Placed',
            'confirmed' => 'Confirmed by Seller',
            'dispatched' => 'Shipped / Out for Delivery',
            'delivered', 'completed' => 'Delivered',
            'cancelled' => 'Cancelled',
            default => ucfirst((string) $this->order_status),
        };
    }

    /**
     * Computes Flipkart-style inclusive GST breakup (5% GST included in total price).
     *
     * @return array{rate: int, taxable: float, cgst: float, sgst: float, total_gst: float, grand_total: float}
     */
    public function gstBreakdown(): array
    {
        $rate = 5;
        $total = round((float) $this->total_amount, 2);
        $taxable = round($total / (1 + ($rate / 100)), 2);
        $totalGst = round($total - $taxable, 2);
        $cgst = round($totalGst / 2, 2);
        $sgst = round($totalGst - $cgst, 2);

        return [
            'rate' => $rate,
            'taxable' => $taxable,
            'cgst' => $cgst,
            'sgst' => $sgst,
            'total_gst' => $totalGst,
            'grand_total' => $total,
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }
}
