<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BrandLogo extends Model
{
    protected $fillable = ['name', 'image', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function imageUrl(): string
    {
        if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://')) {
            return $this->image;
        }
        if (str_starts_with($this->image, 'images/')) {
            return asset($this->image);
        }
        return route('media.show', ['path' => ltrim($this->image, '/')]);
    }
}
