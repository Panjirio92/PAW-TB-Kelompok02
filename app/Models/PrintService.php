<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrintService extends Model
{
    public const TYPES = [
        'print'     => 'Print (unggah file)',
        'fotokopi'  => 'Fotokopi (dokumen dibawa)',
        'scan'      => 'Scan (hasil dikirim online)',
        'finishing' => 'Finishing (jilid, laminating, dll.)',
    ];

    protected $fillable = ['service_name', 'service_type', 'paper_size', 'price_per_unit', 'duplex_price_per_unit'];

    protected function casts(): array
    {
        return [
            'price_per_unit'        => 'decimal:2',
            'duplex_price_per_unit' => 'decimal:2',
        ];
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** Harga grosir, diurutkan dari minimum terkecil. */
    public function priceTiers(): HasMany
    {
        return $this->hasMany(ServicePriceTier::class)->orderBy('min_qty');
    }

    /** Dihitung per lembar (print/fotokopi/scan) atau per unit (finishing)? */
    public function isPerSheet(): bool
    {
        return $this->service_type !== 'finishing';
    }

    /** Apakah pelanggan bisa memilih bolak-balik? */
    public function supportsDuplex(): bool
    {
        return in_array($this->service_type, ['print', 'fotokopi'], true) && $this->duplex_price_per_unit !== null;
    }

    public function getUnitLabelAttribute(): string
    {
        return $this->isPerSheet() ? 'lembar' : 'unit';
    }

    /**
     * Harga per lembar/unit sesuai jumlah (grosir) dan bolak-balik.
     * Ambil tier dengan min_qty terbesar yang masih ≤ jumlah.
     */
    public function priceFor(int $qty, bool $duplex = false): float
    {
        $tier = $this->priceTiers->where('min_qty', '<=', $qty)->sortByDesc('min_qty')->first();

        if ($duplex) {
            return (float) ($tier?->duplex_price_per_unit ?? $this->duplex_price_per_unit ?? $this->price_per_unit);
        }

        return (float) ($tier?->price_per_unit ?? $this->price_per_unit);
    }
}
