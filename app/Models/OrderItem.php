<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id', 'product_id', 'print_service_id',
        'quantity', 'page_count', 'page_range', 'copies', 'duplex',
        'unit_price', 'subtotal', 'document_file', 'result_file',
    ];

    protected function casts(): array
    {
        return [
            'quantity'   => 'integer',
            'page_count' => 'integer',
            'copies'     => 'integer',
            'duplex'     => 'boolean',
            'unit_price' => 'decimal:2',
            'subtotal'   => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function printService(): BelongsTo
    {
        return $this->belongsTo(PrintService::class);
    }

    /**
     * Instruksi cetak untuk staf, contoh:
     * "Hal. 1-5, 8 dari 12 · 3 rangkap · bolak-balik · 9 lembar"
     */
    public function getPrintSummaryAttribute(): ?string
    {
        if (! $this->print_service_id || ! $this->printService) {
            return null;
        }

        if (! $this->printService->isPerSheet()) {
            return "{$this->quantity} unit";
        }

        $parts = [];
        if ($this->page_count) {
            $parts[] = $this->page_range
                ? "Hal. {$this->page_range} dari {$this->page_count}"
                : "Semua {$this->page_count} hal.";
        }
        if ($this->copies > 1) {
            $parts[] = "{$this->copies} rangkap";
        }
        if ($this->duplex) {
            $parts[] = 'bolak-balik';
        }
        $parts[] = "{$this->quantity} lembar";

        return implode(', ', $parts);
    }

    /**
     * Apakah jumlah jasa ini boleh dikoreksi staf?
     * Ya jika jumlahnya berasal dari perkiraan pelanggan (fotokopi, scan, finishing, print dari Word).
     * Tidak untuk print PDF/gambar (sudah dihitung sistem) dan barang ATK (pakai ubah jumlah biasa).
     */
    public function isCorrectable(): bool
    {
        $type = $this->printService?->service_type;

        if (in_array($type, ['fotokopi', 'scan', 'finishing'], true)) {
            return true;
        }

        return $type === 'print'
            && in_array(strtolower(pathinfo((string) $this->document_file, PATHINFO_EXTENSION)), ['doc', 'docx'], true);
    }

    /** Jumlah halaman yang dicetak (memperhitungkan rentang halaman). */
    public function selectedPages(): int
    {
        if ($this->page_range && $this->page_count) {
            return count(\App\Support\PrintCalculator::parsePageRange($this->page_range, $this->page_count));
        }

        return (int) ($this->page_count ?? 1);
    }

    /** Nama item untuk ditampilkan di nota/laporan. */
    public function getItemNameAttribute(): string
    {
        return $this->product?->name ?? $this->printService?->service_name ?? '-';
    }
}
