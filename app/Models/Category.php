<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'icon',
        'badge_color',
        'image',
        'description',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function subcategories(): HasMany
    {
        return $this->hasMany(Subcategory::class)->orderBy('sort_order')->orderBy('name');
    }

    public function activeSubcategories(): HasMany
    {
        return $this->hasMany(Subcategory::class)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function getSeoTitleAttribute(): string
    {
        return $this->meta_title ?: "{$this->name} - Wholesale & Verified Listings | " . SiteSetting::getValue('site_name', 'InfoBazaar');
    }

    public function getSeoDescriptionAttribute(): string
    {
        return $this->meta_description ?: ($this->description ?: "Explore verified {$this->name} products, wholesale stock availability, and seller details.");
    }
}
