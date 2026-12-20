<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Order;
use App\Models\PrintService;
use App\Models\Product;
use App\Models\User;
use App\Support\ShippingCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Data awal yuCopy — Yunus Fotokopi & ATK.
 *
 * Akun demo (password semua: "password"):
 *   - pemilik@yunusfotokopi.test   → Pemilik
 *   - staf@yunusfotokopi.test      → Staf
 *   - pelanggan@yunusfotokopi.test → Pelanggan
 *
 * Jalankan: php artisan migrate:fresh --seed
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Seeder boleh mengisi kolom apa pun (termasuk created_at) tanpa $fillable.
        Model::unguarded(function () {
            $users = $this->seedUsers();
            $this->seedCategoriesAndProducts();
            $this->seedPrintServices();
            $this->seedOrders($users);
        });

        // Riwayat 60 hari untuk Statistik & Laporan (tidak dijalankan saat php artisan test
        // agar angka di test tetap pasti)
        if (! app()->runningUnitTests()) {
            $this->call(DemoSalesSeeder::class);
        }
    }

    // ----------------------------------------------------------
    // 1. Users (3 akun demo, satu per role)
    // ----------------------------------------------------------
    private function seedUsers(): array
    {
        $password = Hash::make('password');

        $pemilik = User::create([
            'name'     => 'Pak Yunus',
            'email'    => 'pemilik@yunusfotokopi.test',
            'password' => $password,
            'role'     => 'pemilik',
            'phone'    => '081234567890',
        ]);

        $staf = User::create([
            'name'     => 'Andi Saputra',
            'email'    => 'staf@yunusfotokopi.test',
            'password' => $password,
            'role'     => 'staf',
            'phone'    => '081298765432',
        ]);

        $pelanggan = User::create([
            'name'     => 'Rina Mahasiswa',
            'email'    => 'pelanggan@yunusfotokopi.test',
            'password' => $password,
            'role'     => 'pelanggan',
            'phone'    => '085711223344',
        ]);

        return compact('pemilik', 'staf', 'pelanggan');
    }

    // ----------------------------------------------------------
    // 2 & 3. Kategori + Produk ATK
    // ----------------------------------------------------------
    private function seedCategoriesAndProducts(): void
    {
        $alatTulis = Category::create([
            'name'        => 'Alat Tulis',
            'description' => 'Pulpen, pensil, penghapus, spidol, dan penggaris',
        ]);
        $kertas = Category::create([
            'name'        => 'Kertas & Buku',
            'description' => 'Kertas HVS berbagai ukuran, buku tulis, dan sticky notes',
        ]);
        $map = Category::create([
            'name'        => 'Map & Perlengkapan Berkas',
            'description' => 'Map plastik, map kertas, binder clip, dan staples',
        ]);

        $products = [
            [$alatTulis, 'ATK-001', 'Pulpen Standard AE7 Hitam',       3000,  120, 'pcs'],
            [$alatTulis, 'ATK-002', 'Pensil 2B Faber-Castell',         5000,   80, 'pcs'],
            [$kertas,    'ATK-003', 'Kertas HVS A4 80gsm Sinar Dunia', 55000,  25, 'rim'],
            [$map,       'ATK-004', 'Map Plastik Kancing Transparan',  4000,   60, 'pcs'],
            [$map,       'ATK-005', 'Binder Clip No. 107 (1 Box)',     8000,    8, 'box'], // stok < 10 → muncul di "Stok Menipis"
        ];

        foreach ($products as [$category, $code, $name, $price, $stock, $unit]) {
            $category->products()->create(compact('code', 'name', 'price', 'stock', 'unit'));
        }
    }

    // ----------------------------------------------------------
    // 4. Layanan Percetakan
    // ----------------------------------------------------------
    private function seedPrintServices(): void
    {
        // [nama, tipe, ukuran, harga/lembar, harga/lembar bolak-balik, grosir [min => [harga, harga bb]]]
        $services = [
            ['Print Hitam Putih',         'print',     'A4',    500,  800,  [100 => [400, 700], 500 => [350, 600]]],
            ['Print Warna Standar',       'print',     'A4',    1500, 2500, [50 => [1300, 2200]]],
            ['Print Full Color / Grafik', 'print',     'A4',    3000, null, []],
            ['Fotokopi Hitam Putih',      'fotokopi',  'A4/F4', 300,  500,  [100 => [250, 400], 500 => [200, 350]]],
            ['Scan Dokumen ke PDF',       'scan',      'A4/F4', 1000, null, [20 => [800, null]]],
            ['Jilid Lakban + Mika',       'finishing', 'A4/F4', 5000, null, []],
        ];

        foreach ($services as [$service_name, $service_type, $paper_size, $price_per_unit, $duplex_price_per_unit, $tiers]) {
            $service = PrintService::create(compact('service_name', 'service_type', 'paper_size', 'price_per_unit', 'duplex_price_per_unit'));

            foreach ($tiers as $min_qty => [$tierPrice, $tierDuplex]) {
                $service->priceTiers()->create([
                    'min_qty'               => $min_qty,
                    'price_per_unit'        => $tierPrice,
                    'duplex_price_per_unit' => $tierDuplex,
                ]);
            }
        }
    }

    // ----------------------------------------------------------
    // 5 & 6. Pesanan + Item
    // subtotal, shipping_cost, dan total_amount DIHITUNG, bukan diketik manual.
    // Stok produk di atas dianggap stok SETELAH pesanan ini, jadi tidak dikurangi lagi.
    // ----------------------------------------------------------
    private function seedOrders(array $users): void
    {
        $product = fn (string $code) => Product::where('code', $code)->firstOrFail();

        // Titik antar contoh: ±0,5 km dari toko (mengikuti STORE_LAT/STORE_LNG di .env)
        $demoLat = config('yucopy.store.lat') + 0.0043;
        $demoLng = config('yucopy.store.lng') + 0.0027;
        $service = fn (string $name) => PrintService::where('service_name', $name)->firstOrFail();

        // File dummy supaya tombol "Unduh Dokumen" / "Unduh Hasil Scan" bisa langsung dicoba.
        $documentPath = 'documents/laporan_paw_kel1.pdf';
        Storage::disk('public')->put($documentPath, $this->dummyPdf('Laporan PAW Kelompok 1'));
        $scanPath = 'scans/hasil_scan_ktm_rina.pdf';
        Storage::disk('public')->put($scanPath, $this->dummyPdf('Hasil scan KTM & KRS - Rina'));
        // Contoh bukti bayar (dipakai juga oleh DemoSalesSeeder)
        Storage::disk('public')->put('payments/contoh_bukti_transfer.pdf', $this->dummyPdf('Contoh bukti transfer'));

        $orders = [
            // --- Dari file SQL ---
            [
                'invoice_number'   => 'YC-20261129-001',
                'staff_id'         => $users['staf']->id,
                'delivery_method'  => 'pickup',
                'delivery_address' => null,
                'status'           => 'siap_diambil',
                'notes'            => 'Tolong dijilid sekalian ya kak',
                'created_at'       => '2026-11-29 09:15:00',
                'items'            => [
                    ['service' => $service('Print Hitam Putih'),   'qty' => 32, 'pages' => 32, 'file' => $documentPath],
                    ['service' => $service('Jilid Lakban + Mika'), 'qty' => 1],
                ],
            ],
            [
                'invoice_number'   => 'YC-20261129-002',
                'staff_id'         => $users['staf']->id,
                'delivery_method'  => 'delivery',
                'delivery_address'     => 'Jl. Minangkabau No. 12, Kost Putri Melati Kamar 4',
                'delivery_lat'         => $demoLat,
                'delivery_lng'         => $demoLng,
                'delivery_landmark'    => 'Masuk gang sebelah warung Bu Sri, pagar hijau',
                'delivery_distance_km' => ShippingCalculator::distanceFromStore($demoLat, $demoLng),
                'courier_info'         => 'Kurir toko: Andi',
                'status'           => 'sedang_diantar',
                'notes'            => 'Titip di depan pagar kalau belum keluar',
                'created_at'       => '2026-11-29 13:40:00',
                'items'            => [
                    ['product' => $product('ATK-003'), 'qty' => 1],
                    ['product' => $product('ATK-001'), 'qty' => 1],
                ],
            ],
            // --- Tambahan untuk demo dashboard & laporan ---
            [
                'invoice_number'   => 'YC-20261128-001',
                'staff_id'         => $users['pemilik']->id,
                'delivery_method'  => 'pickup',
                'delivery_address' => null,
                'status'           => 'selesai',
                'notes'            => null,
                'created_at'       => '2026-11-28 10:05:00',
                'completed_at'     => '2026-11-28 13:40:00',
                'items'            => [
                    ['service' => $service('Fotokopi Hitam Putih'), 'qty' => 50, 'pages' => 25, 'copies' => 2],
                    ['product' => $product('ATK-004'), 'qty' => 2],
                ],
            ],
            [
                'invoice_number'   => 'YC-20261130-001',
                'staff_id'         => null, // belum ditangani staf
                'delivery_method'  => 'pickup',
                'delivery_address' => null,
                'status'           => 'menunggu',
                'notes'            => 'Print warna untuk poster tugas',
                'created_at'       => '2026-11-30 08:30:00',
                'items'            => [
                    ['service' => $service('Print Warna Standar'), 'qty' => 10, 'pages' => 10],
                ],
            ],
            [
                'invoice_number'   => 'YC-20261128-002',
                'staff_id'         => $users['staf']->id,
                'delivery_method'  => 'pickup',
                'delivery_address' => null,
                'status'           => 'selesai',
                'notes'            => 'Scan KTM dan KRS untuk daftar beasiswa',
                'created_at'       => '2026-11-28 15:20:00',
                'completed_at'     => '2026-11-28 16:05:00',
                'items'            => [
                    ['service' => $service('Scan Dokumen ke PDF'), 'qty' => 5, 'pages' => 5, 'result' => $scanPath],
                ],
            ],
        ];

        foreach ($orders as $data) {
            $items = $data['items'];
            unset($data['items']);

            // subtotal = quantity × unit_price
            $rows = [];
            foreach ($items as $item) {
                $unitPrice = isset($item['product'])
                    ? $item['product']->price
                    : $item['service']->priceFor($item['qty']); // otomatis harga grosir

                $rows[] = [
                    'product_id'       => $item['product']->id ?? null,
                    'print_service_id' => $item['service']->id ?? null,
                    'quantity'         => $item['qty'],
                    'page_count'       => $item['pages'] ?? null,
                    'copies'           => $item['copies'] ?? 1,
                    'unit_price'       => $unitPrice,
                    'subtotal'         => $item['qty'] * $unitPrice,
                    'document_file'    => $item['file'] ?? null,
                    'result_file'      => $item['result'] ?? null,
                    'created_at'       => $data['created_at'],
                    'updated_at'       => $data['created_at'],
                ];
            }

            // ongkir: delivery ≤ 2 km = Rp 5.000, pickup = Rp 0
            $shippingCost = $data['delivery_method'] === 'delivery' ? Order::SHIPPING_COST : 0;

            $order = Order::create($data + [
                'customer_id'   => $users['pelanggan']->id,
                'shipping_cost' => $shippingCost,
                'total_amount'  => array_sum(array_column($rows, 'subtotal')) + $shippingCost,
                'updated_at'    => $data['created_at'],
            ]);

            $order->items()->createMany($rows);

            // Jasa cetak ≥ batas → wajib bayar di muka
            $servicesTotal = collect($rows)->whereNotNull('print_service_id')->sum('subtotal');
            $order->update(['requires_prepayment' => $servicesTotal >= config('yucopy.payment.prepay_min_service')]);
        }

        $this->seedPayments($users);
    }

    /**
     * Pembayaran contoh:
     *   - pesanan selesai → dibayar tunai saat diambil
     *   - YC-20261129-001 (wajib bayar di muka) → transfer sudah diterima
     *   - YC-20261130-001 → pelanggan sudah unggah bukti QRIS, menunggu dicek staf
     */
    private function seedPayments(array $users): void
    {
        foreach (Order::where('status', 'selesai')->get() as $order) {
            $order->payments()->create([
                'method' => 'tunai', 'amount' => $order->total_amount, 'status' => 'diterima',
                'note' => 'Dibayar di toko', 'verified_by' => $users['staf']->id, 'verified_at' => $order->completed_at,
            ]);
        }

        $prepaid = Order::where('invoice_number', 'YC-20261129-001')->first();
        $prepaid->payments()->create([
            'method' => 'transfer', 'amount' => $prepaid->total_amount, 'status' => 'diterima',
            'proof_file' => 'payments/contoh_bukti_transfer.pdf',
            'reference' => '2611290940117', 'reference_key' => '2611290940117',
            'verified_by' => $users['staf']->id, 'verified_at' => '2026-11-29 09:40:00',
        ]);

        $pending = Order::where('invoice_number', 'YC-20261130-001')->first();
        $pending->payments()->create([
            'method' => 'qris', 'amount' => $pending->total_amount, 'status' => 'menunggu',
            'proof_file' => 'payments/contoh_bukti_transfer.pdf',
            'reference' => '465275536', 'reference_key' => '465275536',
        ]);

        Order::all()->each->syncPayment();
    }

    /** PDF satu halaman minimal (tanpa package) sebagai contoh file unggahan. */
    private function dummyPdf(string $text): string
    {
        $stream = "BT /F1 18 Tf 72 760 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length ' . strlen($stream) . " >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
    }
}
