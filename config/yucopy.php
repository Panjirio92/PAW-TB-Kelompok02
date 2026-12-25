<?php

/**
 * Pengaturan toko yuCopy. Nilai bisa diubah di .env tanpa menyentuh kode.
 */
return [
    'store' => [
        'name'    => env('STORE_NAME', 'Yunus Fotokopi & ATK'),
        'address' => env('STORE_ADDRESS', 'Alamat toko (ubah STORE_ADDRESS di .env)'),
        // Koordinat toko: dipakai sebagai titik awal hitung jarak ongkir.
        // Cara mengisi: buka Google Maps → klik kanan lokasi toko → salin angka koordinat.
        'lat'     => (float) env('STORE_LAT', -6.2145277),
        'lng'     => (float) env('STORE_LNG', 106.8430436),
        // Nomor WA toko (format 62...), dipakai tombol "Hubungi toko"
        'whatsapp' => env('STORE_WHATSAPP', '6281298851661'),
    ],

    'shipping' => [
        'base_fee' => 5000,  // ongkir untuk jarak ≤ base_km (juga tarif jika lokasi peta tidak tersedia)
        'base_km'  => 2,
        'per_km'   => 2000,  // tambahan per km (dibulatkan ke atas) setelah base_km
        'max_km'   => 10,    // di atas jarak ini pesanan antar ditolak
    ],

    // Pembayaran (tanpa API berbayar: QRIS statis + transfer, bukti diverifikasi staf)
    'payment' => [
        // Jasa cetak senilai ini ke atas wajib dibayar sebelum diproses (cegah pesanan fiktif)
        'prepay_min_service' => 20000,
        'bank_name'          => env('STORE_BANK_NAME', 'BCA'),
        'bank_account'       => env('STORE_BANK_ACCOUNT', '1234567890'),
        'bank_holder'        => env('STORE_BANK_HOLDER', 'Yunus'),
        // Ganti dengan gambar QRIS asli toko (simpan di folder public/)
        'qris_image'         => env('STORE_QRIS_IMAGE', 'images/qris-contoh.svg'),
    ],

    // Jam buka toko. closed_days: 1 = Senin ... 7 = Minggu
    'hours' => [
        'open'        => env('STORE_OPEN', '07:00'),
        'close'       => env('STORE_CLOSE', '21:00'),
        'closed_days' => array_filter(array_map('intval', explode(',', (string) env('STORE_CLOSED_DAYS', '')))),
    ],

    // Batas ukuran unggahan (KB)
    'upload_max_kb' => 10240,
];
