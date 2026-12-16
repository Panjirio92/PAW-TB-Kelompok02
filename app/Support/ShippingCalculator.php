<?php

namespace App\Support;

/**
 * Ongkir berdasarkan jarak lurus (haversine) dari toko ke titik antar.
 * Tarif diatur di config/yucopy.php → shipping.
 *
 *   jarak ≤ base_km          → base_fee
 *   jarak > base_km          → base_fee + ceil(jarak - base_km) × per_km
 *   lokasi peta tidak ada    → base_fee (alamat diketik manual)
 */
class ShippingCalculator
{
    /** Jarak dalam km antara dua koordinat (rumus haversine). */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return round($earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a)), 2);
    }

    /** Jarak dari toko ke titik pelanggan. */
    public static function distanceFromStore(float $lat, float $lng): float
    {
        return self::distanceKm(config('yucopy.store.lat'), config('yucopy.store.lng'), $lat, $lng);
    }

    /** Ongkir untuk jarak tertentu (null = lokasi tidak diketahui → tarif dasar). */
    public static function cost(?float $distanceKm): int
    {
        $cfg = config('yucopy.shipping');

        if ($distanceKm === null || $distanceKm <= $cfg['base_km']) {
            return $cfg['base_fee'];
        }

        return $cfg['base_fee'] + (int) ceil($distanceKm - $cfg['base_km']) * $cfg['per_km'];
    }

    public static function isWithinRange(float $distanceKm): bool
    {
        return $distanceKm <= config('yucopy.shipping.max_km');
    }
}
