<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    public const LOW_STOCK = 10;

    protected $fillable = ['category_id', 'code', 'name', 'price', 'stock', 'unit', 'image'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'stock' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** Product::lowStock()->get() → stok < 10 (untuk dashboard). */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->where('stock', '<', self::LOW_STOCK);
    }

    /** URL gambar produk, atau null jika belum ada gambar. */
    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? Storage::url($this->image) : null;
    }
}
