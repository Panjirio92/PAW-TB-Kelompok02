<?php

namespace App\Support;

use App\Models\PrintService;
use InvalidArgumentException;

/**
 * Semua perhitungan jasa cetak ada di sini supaya mudah diuji & dijelaskan.
 *
 *   halaman dipilih  = dari page_range ("1-5, 8") atau semua halaman
 *   lembar           = bolak-balik ? ceil(halaman / 2) × rangkap : halaman × rangkap
 *   harga per lembar = PrintService::priceFor(lembar, bolakBalik)  ← grosir otomatis
 *   subtotal         = lembar × harga per lembar
 */
class PrintCalculator
{
    /**
     * Ubah teks rentang halaman menjadi daftar nomor halaman.
     * Contoh: parsePageRange("1-3, 5", 10) → [1, 2, 3, 5]
     *
     * @throws InvalidArgumentException jika format salah / di luar jumlah halaman
     */
    public static function parsePageRange(string $range, int $maxPage): array
    {
        $range = trim($range);
        if ($range === '') {
            throw new InvalidArgumentException('Rentang halaman kosong.');
        }

        $pages = [];
        foreach (explode(',', $range) as $part) {
            $part = trim($part);

            if (preg_match('/^(\d+)$/', $part, $m)) {
                $start = $end = (int) $m[1];
            } elseif (preg_match('/^(\d+)\s*-\s*(\d+)$/', $part, $m)) {
                [$start, $end] = [(int) $m[1], (int) $m[2]];
            } else {
                throw new InvalidArgumentException("Format \"{$part}\" tidak valid. Contoh yang benar: 1-5, 8, 10-12");
            }

            if ($start < 1 || $end < $start) {
                throw new InvalidArgumentException("Rentang \"{$part}\" tidak valid.");
            }
            if ($end > $maxPage) {
                throw new InvalidArgumentException("Halaman {$end} tidak ada, dokumen hanya {$maxPage} halaman.");
            }

            $pages = array_merge($pages, range($start, $end));
        }

        $pages = array_values(array_unique($pages));
        sort($pages);

        return $pages;
    }

    /** Jumlah lembar kertas yang dipakai (= yang ditagih). */
    public static function sheets(int $pages, int $copies, bool $duplex): int
    {
        $perCopy = $duplex ? (int) ceil($pages / 2) : $pages;

        return $perCopy * $copies;
    }

    /**
     * Hitung lengkap satu item jasa.
     * Untuk finishing (jilid, dll.) $pages diabaikan: jumlah = $copies unit.
     */
    public static function quote(PrintService $service, int $pages, int $copies, bool $duplex): array
    {
        $duplex = $duplex && $service->supportsDuplex();
        $qty = $service->isPerSheet() ? self::sheets($pages, $copies, $duplex) : $copies;
        $unitPrice = $service->priceFor($qty, $duplex);

        return [
            'quantity'   => $qty,
            'duplex'     => $duplex,
            'unit_price' => $unitPrice,
            'subtotal'   => $qty * $unitPrice,
        ];
    }
}
