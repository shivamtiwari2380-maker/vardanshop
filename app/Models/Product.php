<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'user_id',
        'category_id',
        'subcategory_id',
        'title',
        'company_name',
        'slug',
        'listing_type',
        'image',
        'gallery',
        'public_summary',
        'highlights',
        'sizes',
        'material',
        'color',
        'sleeve_pattern',
        'fit_shape',
        'price',
        'old_price',
        'price_unit',
        'info_unlock_price',
        'is_available',
        'availability_status',
        'stock_quantity',
        'min_order_quantity',
        'delivery_days',
        'return_days',
        'city',
        'state',
        'seller_contact_name',
        'seller_phone',
        'seller_whatsapp',
        'seller_email',
        'exact_address',
        'private_details',
        'status',
        'is_featured',
        'show_reviews',
        'rating_avg',
        'reviews_count',
        'views_count',
        'meta_title',
        'meta_description',
        'meta_keywords',
    ];

    /**
     * Never serialize locked seller/private fields in JSON unless explicitly authorized.
     */
    protected $hidden = [
        'seller_contact_name',
        'seller_phone',
        'seller_whatsapp',
        'seller_email',
        'exact_address',
        'private_details',
    ];

    protected function casts(): array
    {
        return [
            'gallery' => 'array',
            'sizes' => 'array',
            'price' => 'decimal:2',
            'old_price' => 'decimal:2',
            'info_unlock_price' => 'decimal:2',
            'is_available' => 'boolean',
            'is_featured' => 'boolean',
            'show_reviews' => 'boolean',
            'rating_avg' => 'decimal:2',
            'reviews_count' => 'integer',
            'stock_quantity' => 'integer',
            'delivery_days' => 'integer',
            'return_days' => 'integer',
            'views_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    public function infoUnlocks(): HasMany
    {
        return $this->hasMany(InfoUnlock::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class)->latest();
    }

    public function visibleReviews(): HasMany
    {
        return $this->hasMany(ProductReview::class)->where('is_visible', true)->latest();
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeNonRealEstate($query)
    {
        return $query->whereHas('category', fn ($q) => $q->where('slug', '!=', 'real-estate'));
    }

    public function displayCompanyName(): string
    {
        return $this->company_name ?: ($this->user?->company_name ?: ($this->user?->name ?: 'VardanShop Partner'));
    }

    /**
     * Return trimmed list of seller-provided color options for this product.
     *
     * @return array<int, string>
     */
    public function availableColors(): array
    {
        $raw = (string) ($this->color ?? '');
        if (trim($raw) === '') {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($item) => trim($item),
            preg_split('/[,\/|]+/', $raw) ?: []
        ))));
    }

    /**
     * Map color names to swatch hex codes for consistent UI previews.
     *
     * @return array<string, string>
     */
    public static function presetColors(): array
    {
        return [
            'Black' => '#111827',
            'White' => '#FFFFFF',
            'Navy Blue' => '#1E3A8A',
            'Royal Blue' => '#2563EB',
            'Sky Blue' => '#38BDF8',
            'Red' => '#DC2626',
            'Maroon' => '#7A003C',
            'Pink' => '#EC4899',
            'Green' => '#16A34A',
            'Yellow' => '#EAB308',
            'Orange' => '#F97316',
            'Purple' => '#9333EA',
            'Grey' => '#6B7280',
            'Brown' => '#92400E',
            'Beige' => '#D6C7A9',
        ];
    }

    public function discountPercent(): int
    {
        $price = (float) ($this->price ?? 0);
        $old = (float) ($this->old_price ?? 0);
        if ($price > 0 && $old > $price) {
            return (int) round((($old - $price) / $old) * 100);
        }
        return 0;
    }

    public function isReturnable(): bool
    {
        return (int) ($this->return_days ?? 7) > 0;
    }

    public function returnPolicyLabel(): string
    {
        $days = (int) ($this->return_days ?? 7);
        if ($days <= 0) {
            return 'Not Returnable';
        }
        return "{$days}-Day Return";
    }

    public function inStock(): bool
    {
        if (!$this->is_available || $this->availability_status === 'out_of_stock') {
            return false;
        }
        if ($this->stock_quantity !== null && $this->stock_quantity <= 0) {
            return false;
        }
        return true;
    }

    public function decrementStock(int $qty): void
    {
        if ($this->stock_quantity === null) {
            return;
        }
        $remaining = max(0, $this->stock_quantity - $qty);
        $this->stock_quantity = $remaining;
        if ($remaining <= 0) {
            $this->is_available = false;
            $this->availability_status = 'out_of_stock';
        }
        $this->save();
    }

    public function effectiveUnlockPrice(): float
    {
        $price = (float) $this->info_unlock_price;
        if ($price > 0) {
            return $price;
        }
        return (float) SiteSetting::getValue('default_unlock_price', '100');
    }

    public function isUnlockedFor(?User $user, ?string $guestToken = null): bool
    {
        if ($user && ($user->isAdmin() || $user->id === $this->user_id)) {
            return true;
        }

        $query = $this->infoUnlocks()->where('payment_status', 'paid');

        return $query->where(function ($q) use ($user, $guestToken) {
            if ($user) {
                $q->where('user_id', $user->id);
            }
            if ($guestToken) {
                $hash = hash_hmac('sha256', $guestToken, (string) config('app.key'));
                if ($user) {
                    $q->orWhere('guest_token_hash', $hash);
                } else {
                    $q->where('guest_token_hash', $hash);
                }
            }
            if (!$user && !$guestToken) {
                $q->whereRaw('1 = 0');
            }
        })->exists();
    }

    public function resolveImagePath(?string $path): string
    {
        if (!$path) {
            return asset('images/placeholder-product.svg');
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        if (str_starts_with($path, 'images/')) {
            return asset($path);
        }
        return route('media.show', ['path' => ltrim($path, '/')]);
    }

    public function imageUrl(): string
    {
        return $this->resolveImagePath($this->image);
    }

    /**
     * Returns up to 4 image URLs (main image + up to 3 gallery images).
     */
    public function allImageUrls(): array
    {
        $paths = [];
        if ($this->image) {
            $paths[] = $this->image;
        }
        if (is_array($this->gallery)) {
            foreach ($this->gallery as $g) {
                if ($g && !in_array($g, $paths, true)) {
                    $paths[] = $g;
                }
            }
        }
        $paths = array_slice($paths, 0, 4);

        if (empty($paths)) {
            return [asset('images/placeholder-product.svg')];
        }

        return array_map(fn ($p) => $this->resolveImagePath($p), $paths);
    }

    public function availabilityMeta(): array
    {
        if (!$this->inStock()) {
            return ['label' => 'Out of Stock', 'color' => 'rose'];
        }
        return match ($this->availability_status) {
            'wholesale_ready' => ['label' => 'In Stock', 'color' => 'emerald'],
            'limited_stock' => ['label' => 'Few Left', 'color' => 'amber'],
            default => ['label' => 'In Stock', 'color' => 'emerald'],
        };
    }

    public function getSeoTitleAttribute(): string
    {
        return $this->meta_title ?: "{$this->title} - {$this->category?->name} | VardanShop";
    }

    public function getSeoDescriptionAttribute(): string
    {
        return $this->meta_description ?: str($this->public_summary)->limit(155)->toString();
    }
}
