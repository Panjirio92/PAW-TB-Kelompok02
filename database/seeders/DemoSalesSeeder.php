<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\PrintService;
use App\Models\Product;
use App\Models\User;
use App\Support\PrintCalculator;
use App\Support\ShippingCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Riwayat penjualan 60 hari terakhir supaya halaman Statistik & Laporan terisi saat demo.
 * Angka acak tapi SELALU SAMA setiap kali seed (mt_srand), pola dibuat mirip toko fotokopi
 * dekat kampus: ramai pagi & siang hari kerja, Sabtu setengah hari, Minggu sepi.
 *
 * Stok produk TIDAK dikurangi (dianggap transaksi masa lalu).
 */
class DemoSalesSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(2026);

        Model::unguarded(function () {
            $customers = $this->demoCustomers();
            $staff = User::whereIn('role', ['staf', 'pemilik'])->pluck('id')->all();
            $products = Product::all();
            $services = PrintService::with('priceTiers')->get()->groupBy('service_type');
            $guests = ['Dimas', 'Sari', 'Putri Ayu', 'Fajar', 'Bu Rahma', 'Kevin', 'Nadia', 'Pak Darto', 'Lia', 'Reza'];

            foreach (range(60, 1) as $daysAgo) {
                $date = now()->subDays($daysAgo)->startOfDay();
                $perDay = match ($date->dayOfWeekIso) {
                    7       => mt_rand(0, 2),  // Minggu
                    6       => mt_rand(3, 6),  // Sabtu
                    default => mt_rand(4, 9),
                };

                for ($n = 0; $n < $perDay; $n++) {
                    $createdAt = $date->copy()->setTime($this->busyHour($date->dayOfWeekIso), mt_rand(0, 59));
                    $this->createOrder($createdAt, $customers, $staff, $products, $services, $guests);
                }
            }
        });
    }

    /** Akun pelanggan tambahan untuk variasi data. */
    private function demoCustomers(): array
    {
        $ids = User::where('role', 'pelanggan')->pluck('id')->all();

        foreach ([['Bagas Pratama', '081311112222'], ['Citra Lestari', '085244443333'], ['Yoga Saputra', '087855556666']] as $i => [$name, $phone]) {
            $ids[] = User::firstOrCreate(
                ['email' => 'pelanggan' . ($i + 2) . '@yunusfotokopi.test'],
                ['name' => $name, 'phone' => $phone, 'password' => 'password', 'role' => 'pelanggan']
            )->id;
        }

        return $ids;
    }

    /** Jam pesanan berbobot: puncak 08–10 dan 12–15. */
    private function busyHour(int $dayOfWeek): int
    {
        $weights = [7 => 2, 8 => 5, 9 => 6, 10 => 4, 11 => 3, 12 => 5, 13 => 6, 14 => 5, 15 => 4, 16 => 3, 17 => 2, 18 => 2, 19 => 3, 20 => 1];
        if ($dayOfWeek === 6) {
            $weights = array_filter($weights, fn ($h) => $h <= 14, ARRAY_FILTER_USE_KEY); // Sabtu tutup jam 15
        }

        $pick = mt_rand(1, array_sum($weights));
        foreach ($weights as $hour => $weight) {
            if (($pick -= $weight) <= 0) {
                return $hour;
            }
        }

        return 9;
    }

    private function createOrder(Carbon $createdAt, array $customers, array $staff, $products, $services, array $guests): void
    {
        $rows = [];
        foreach (range(1, mt_rand(1, 3)) as $_) {
            $roll = mt_rand(1, 100);

            if ($roll <= 35) {
                // Barang ATK
                $product = $products->random();
                $qty = $product->unit === 'rim' ? 1 : mt_rand(1, 5);
                $rows[] = ['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => $product->price, 'subtotal' => $qty * $product->price];
                continue;
            }

            [$type, $pages, $copies] = match (true) {
                $roll <= 65 => ['print', mt_rand(3, 60), mt_rand(1, 2)],
                $roll <= 85 => ['fotokopi', mt_rand(5, 40), mt_rand(1, 6)],
                $roll <= 93 => ['scan', mt_rand(1, 10), 1],
                default     => ['finishing', 1, mt_rand(1, 2)],
            };
            $service = $this->pickService($services[$type]);
            $duplex = $service->supportsDuplex() && mt_rand(0, 2) === 0;
            $quote = PrintCalculator::quote($service, $pages, $copies, $duplex);

            $rows[] = [
                'print_service_id' => $service->id,
                'quantity'         => $quote['quantity'],
                'page_count'       => $service->isPerSheet() ? $pages : null,
                'copies'           => $copies,
                'duplex'           => $quote['duplex'],
                'unit_price'       => $quote['unit_price'],
                'subtotal'         => $quote['subtotal'],
            ];
        }

        // ±30% diantar, jarak 0,3–6 km
        $isDelivery = mt_rand(1, 100) <= 30;
        $lat = $lng = $distance = null;
        if ($isDelivery) {
            $lat = config('yucopy.store.lat') + mt_rand(-500, 500) / 10000;
            $lng = config('yucopy.store.lng') + mt_rand(-500, 500) / 10000;
            $distance = ShippingCalculator::distanceFromStore($lat, $lng);
        }
        $shipping = $isDelivery ? ShippingCalculator::cost($distance) : 0;

        // Pesanan 2 hari terakhir sebagian masih berjalan; ±5% dibatalkan
        $status = 'selesai';
        if ($createdAt->greaterThan(now()->subDays(2))) {
            $status = ['menunggu', 'diproses', $isDelivery ? 'sedang_diantar' : 'siap_diambil', 'selesai'][mt_rand(0, 3)];
        }
        if (mt_rand(1, 100) <= 5) {
            $status = 'dibatalkan';
        }
        $cancelReasons = ['Pelanggan minta batal lewat WhatsApp', 'File tidak bisa dibuka, pelanggan tidak membalas', 'Barang kosong dan pelanggan tidak mau diganti', 'Pelanggan tidak datang mengambil'];
        $finishedAt = $createdAt->copy()->addMinutes(mt_rand(30, 300));
        if ($finishedAt->isFuture()) {
            $finishedAt = now();
        }

        $isGuest = mt_rand(1, 100) <= 40;
        $guestName = $guests[array_rand($guests)];

        $order = Order::create([
            'invoice_number'       => $this->nextInvoice($createdAt),
            'customer_id'          => $isGuest ? null : $customers[array_rand($customers)],
            'guest_name'           => $isGuest ? $guestName : null,
            'guest_phone'          => $isGuest ? '08' . mt_rand(1100000000, 9899999999) : null,
            'staff_id'             => $status === 'menunggu' ? null : $staff[array_rand($staff)],
            'delivery_method'      => $isDelivery ? 'delivery' : 'pickup',
            'delivery_lat'         => $lat,
            'delivery_lng'         => $lng,
            'delivery_distance_km' => $distance,
            'delivery_landmark'    => $isDelivery ? 'Contoh patokan pengantaran' : null,
            'shipping_cost'        => $shipping,
            'total_amount'         => array_sum(array_column($rows, 'subtotal')) + $shipping,
            'status'               => $status,
            'completed_at'         => $status === 'selesai' ? $finishedAt : null,
            'cancelled_at'         => $status === 'dibatalkan' ? $finishedAt : null,
            'cancel_reason'        => $status === 'dibatalkan' ? $cancelReasons[array_rand($cancelReasons)] : null,
            'created_at'           => $createdAt,
            'updated_at'           => $createdAt,
        ]);

        foreach ($rows as $row) {
            $order->items()->create($row + ['created_at' => $createdAt, 'updated_at' => $createdAt]);
        }

        // Wajib bayar di muka jika jasa cetak ≥ batas
        $servicesTotal = collect($rows)->whereNotNull('print_service_id')->sum('subtotal');
        $prepay = $servicesTotal >= config('yucopy.payment.prepay_min_service');
        $order->update([
            'requires_prepayment' => $prepay,
            'estimated_ready_at'  => in_array($status, ['diproses', 'siap_diambil', 'sedang_diantar']) ? $createdAt->copy()->addHours(2) : null,
        ]);

        // Pembayaran: wajib-bayar-dulu → QRIS/transfer di awal; lainnya → saat diambil (tunai/QRIS)
        $verifier = $order->staff_id ?? $staff[array_rand($staff)];
        if ($prepay && $status !== 'dibatalkan') {
            if ($status === 'menunggu') {
                if (mt_rand(0, 1)) { // sebagian sudah unggah bukti, menunggu dicek
                    $order->payments()->create(['method' => 'qris', 'amount' => $order->total_amount, 'status' => 'menunggu',
                        'proof_file' => 'payments/contoh_bukti_transfer.pdf', 'created_at' => $createdAt, 'updated_at' => $createdAt]);
                }
            } else {
                $paidAt = $createdAt->copy()->addMinutes(mt_rand(5, 40));
                $order->payments()->create(['method' => mt_rand(0, 1) ? 'qris' : 'transfer', 'amount' => $order->total_amount,
                    'status' => 'diterima', 'proof_file' => 'payments/contoh_bukti_transfer.pdf', 'verified_by' => $verifier,
                    'verified_at' => $paidAt, 'created_at' => $paidAt, 'updated_at' => $paidAt]);
            }
        } elseif ($status === 'selesai') {
            $order->payments()->create(['method' => mt_rand(1, 100) <= 65 ? 'tunai' : 'qris', 'amount' => $order->total_amount,
                'status' => 'diterima', 'note' => 'Dibayar saat diambil/diterima', 'verified_by' => $verifier,
                'verified_at' => $finishedAt, 'created_at' => $finishedAt, 'updated_at' => $finishedAt]);
        }
        $order->syncPayment();

        if ($status === 'dibatalkan') {
            $order->logs()->create([
                'message'    => "Pesanan dibatalkan. Alasan: {$order->cancel_reason}",
                'user_id'    => $order->staff_id,
                'created_at' => $finishedAt,
                'updated_at' => $finishedAt,
            ]);
        }
    }

    /**
     * Pilih layanan dalam satu jenis. Print hitam putih paling sering dipesan,
     * print warna jarang, full color paling jarang (seperti toko sungguhan).
     */
    private function pickService($candidates): PrintService
    {
        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        $sorted = $candidates->sortBy('price_per_unit')->values(); // termurah = paling laku
        $weights = [70, 22, 8];
        $pick = mt_rand(1, array_sum(array_slice($weights, 0, $sorted->count())));
        foreach ($sorted as $i => $service) {
            if (($pick -= $weights[$i] ?? 1) <= 0) {
                return $service;
            }
        }

        return $sorted->first();
    }

    private function nextInvoice(Carbon $date): string
    {
        $prefix = 'YC-' . $date->format('Ymd') . '-';
        $last = Order::where('invoice_number', 'like', $prefix . '%')->max('invoice_number');

        return $prefix . str_pad((string) ($last ? (int) substr($last, -3) + 1 : 1), 3, '0', STR_PAD_LEFT);
    }
}
