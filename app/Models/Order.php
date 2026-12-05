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
        'unit_price',
        'total_amount',
        'discount_amount',
        'payment_method',
        'payment_status',
        'order_status',
        'gateway_payment_id',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'quantity' => 'integer',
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
}
