<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePriceTier extends Model
{
    protected $fillable = ['print_service_id', 'min_qty', 'price_per_unit', 'duplex_price_per_unit'];

    protected function casts(): array
    {
        return [
            'min_qty'               => 'integer',
            'price_per_unit'        => 'decimal:2',
            'duplex_price_per_unit' => 'decimal:2',
        ];
    }

    public function printService(): BelongsTo
    {
        return $this->belongsTo(PrintService::class);
    }
}
