<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintService;
use App\Models\Product;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class HomeController extends Controller
{
    /**
     * Beranda.
     */
    public function index()
    {
        $featuredProducts = Product::with('category')->where('stock', '>', 0)->latest()->take(4)->get();

        // Papan daftar harga: urut sesuai jenis (print → fotokopi → scan → finishing)
        $typeOrder = array_keys(PrintService::TYPES);
        $services = PrintService::with('priceTiers')->get()
            ->sortBy(fn ($s) => [array_search($s->service_type, $typeOrder), $s->price_per_unit])
            ->values();

        return view('front.home', compact('featuredProducts', 'services'));
    }

    /**
     * Katalog produk ATK dengan pencarian, filter kategori, dan urutan.
     */
    public function products(Request $request)
    {
        $query = Product::with('category');

        // 1. Pencarian nama / kode
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%");
            });
        }

        // 2. Filter kategori
        if ($request->filled('category')) {
            $query->where('category_id', $request->input('category'));
        }

        // 3. Urutan
        switch ($request->input('sort')) {
            case 'price_asc':
                $query->orderBy('price');
                break;
            case 'price_desc':
                $query->orderByDesc('price');
                break;
            case 'name_asc':
                $query->orderBy('name');
                break;
            default:
                $query->latest();
                break;
        }

        $products = $query->paginate(12)->withQueryString();
        $categories = Category::orderBy('name')->get();

        return view('front.products', compact('products', 'categories'));
    }

    /**
     * Daftar layanan percetakan + form unggah file.
     */
    public function services(Request $request)
    {
        $query = PrintService::with('priceTiers');

        if ($request->filled('type')) {
            $query->where('service_type', $request->input('type'));
        }

        if ($request->filled('search')) {
            $query->where('service_name', 'like', '%' . $request->input('search') . '%');
        }

        switch ($request->input('sort')) {
            case 'price_desc':
                $query->orderByDesc('price_per_unit');
                break;
            case 'name_asc':
                $query->orderBy('service_name');
                break;
            default:
                $query->orderBy('price_per_unit');
                break;
        }

        $services = $query->get();

        return view('front.services', compact('services'));
    }

    /**
     * Form pesan satu layanan + kalkulator harga (halaman, rangkap, bolak-balik, grosir).
     */
    public function serviceOrder(PrintService $printService)
    {
        $printService->load('priceTiers');

        // Data untuk kalkulator JavaScript (rumus sama dengan App\Support\PrintCalculator)
        $calculator = [
            'type'     => $printService->service_type,
            'perSheet' => $printService->isPerSheet(),
            'price'    => (float) $printService->price_per_unit,
            'duplex'   => $printService->duplex_price_per_unit !== null ? (float) $printService->duplex_price_per_unit : null,
            'unit'     => $printService->unit_label,
            'tiers'    => $printService->priceTiers->map(fn ($tier) => [
                'min'    => $tier->min_qty,
                'price'  => (float) $tier->price_per_unit,
                'duplex' => $tier->duplex_price_per_unit !== null ? (float) $tier->duplex_price_per_unit : null,
            ])->values(),
        ];

        return view('front.service-order', ['service' => $printService, 'calculator' => $calculator]);
    }

    /**
     * Pelanggan mengunduh hasil scan miliknya (atau staf/pemilik).
     */
    public function downloadResult(Request $request, OrderItem $orderItem)
    {
        abort_unless($this->canSeeOrder($request, $orderItem->order), 403,
            'Hasil scan ini bukan milik Anda. Buka Cek Pesanan dan masukkan 4 digit terakhir nomor WhatsApp pemesan.');

        if (! $orderItem->result_file || ! Storage::disk('public')->exists($orderItem->result_file)) {
            return back()->with('error', 'Hasil scan belum tersedia.');
        }

        $extension = pathinfo($orderItem->result_file, PATHINFO_EXTENSION);

        return Storage::disk('public')->download(
            $orderItem->result_file,
            "hasil-scan_{$orderItem->order->invoice_number}.{$extension}"
        );
    }

    /**
     * Pemesan mengunggah bukti bayar (QRIS / transfer) → menunggu verifikasi staf.
     */
    public function uploadPayment(Request $request, Order $order)
    {
        abort_unless($this->canSeeOrder($request, $order), 403);

        if (! $order->canUploadPayment()) {
            return back()->with('error', $order->hasPendingPayment()
                ? 'Bukti bayar sebelumnya masih dicek toko.'
                : 'Pesanan ini tidak perlu dibayar lagi.');
        }

        $request->validate([
            'method'    => 'required|in:qris,transfer',
            'reference' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9 \-]+$/'],
            'proof'     => 'required|file|mimes:jpg,png,pdf|max:5120',
        ], [
            'method.required' => 'Pilih cara bayar.',
            'reference.regex' => 'Nomor referensi hanya berisi huruf, angka, spasi, atau tanda hubung.',
            'reference.max'   => 'Nomor referensi maksimal 64 karakter.',
            'proof.required'  => 'Unggah foto atau screenshot bukti bayar.',
            'proof.mimes'     => 'Bukti bayar harus JPG, PNG, atau PDF.',
            'proof.max'       => 'Ukuran bukti bayar maksimal 5 MB.',
        ]);

        // Satu nomor referensi = satu pembayaran. Bukti yang sama tidak bisa dipakai dua kali.
        if (Payment::findDuplicateReference($request->reference)) {
            return back()->withInput()->withErrors([
                'reference' => 'Nomor referensi ini sudah dipakai untuk pembayaran lain. Periksa lagi nomornya, atau hubungi toko.',
            ]);
        }

        $reference = $request->filled('reference') ? trim($request->reference) : null;
        $order->payments()->create([
            'method'        => $request->input('method'),
            'amount'        => $order->balance,
            'status'        => 'menunggu',
            'proof_file'    => $request->file('proof')->store('payments', 'public'),
            'reference'     => $reference,
            'reference_key' => Payment::referenceKey($reference),
        ]);
        $order->syncPayment();
        $order->log('Pemesan mengunggah bukti bayar ' . rupiah($order->balance) . ' via ' . strtoupper($request->input('method'))
            . ($reference ? " (ref {$reference})" : '') . '.', $request->user());

        return back()->with('success', 'Bukti bayar terkirim. Toko akan mengecek dan mengonfirmasi.');
    }

    /**
     * Pemesan membatalkan sendiri: hanya saat status Menunggu dan belum ada pembayaran.
     */
    public function cancelOwn(Request $request, Order $order)
    {
        abort_unless($this->canSeeOrder($request, $order), 403);

        $request->validate([
            'reason' => 'nullable|string|max:200',
        ], [
            'reason.max' => 'Alasan maksimal 200 karakter.',
        ]);

        if ($order->status !== 'menunggu') {
            return back()->with('error', 'Pesanan sudah mulai dikerjakan toko. Hubungi toko lewat WhatsApp untuk membatalkan.');
        }
        if ($order->payments()->whereNotIn('status', ['ditolak', 'dibatalkan'])->exists()) {
            return back()->with('error', 'Sudah ada pembayaran untuk pesanan ini. Hubungi toko agar dana bisa dikembalikan.');
        }

        $order->cancel($request->filled('reason') ? $request->reason : 'Dibatalkan oleh pemesan', $request->user());

        return back()->with('success', "Pesanan {$order->invoice_number} dibatalkan.");
    }

    /**
     * Cek status pesanan via nomor invoice (bisa tanpa login).
     * Jika pelanggan login, sekaligus tampilkan riwayat pesanannya.
     */
    public function tracking(Request $request)
    {
        $order = null;
        $notFound = false;
        $phoneMismatch = false;

        if ($request->filled('invoice')) {
            $request->validate([
                'invoice' => 'string|max:50',
                'phone4'  => 'nullable|digits:4',
            ], [
                'phone4.digits' => 'Isi tepat 4 digit terakhir nomor WhatsApp.',
            ]);

            $order = Order::with('items.product', 'items.printService', 'customer', 'logs', 'payments')
                ->where('invoice_number', strtoupper(trim($request->input('invoice'))))
                ->first();

            $notFound = $order === null;

            // Verifikasi 4 digit terakhir nomor WA → simpan di sesi browser ini
            if ($order && $request->filled('phone4')) {
                if ($order->phoneEndsWith($request->phone4)) {
                    $request->session()->push('verified_orders', $order->id);
                } else {
                    $phoneMismatch = true;
                }
            }
        }

        // Status selalu terlihat; alamat, catatan & hasil scan hanya untuk pemesan / toko
        $canSeeDetail = $order && $this->canSeeOrder($request, $order);

        $myOrders = collect();
        if ($request->user()?->role === 'pelanggan') {
            $myOrders = $request->user()->orders()->latest()->take(10)->get();
        }

        return view('front.tracking', compact('order', 'notFound', 'phoneMismatch', 'canSeeDetail', 'myOrders'));
    }

    /**
     * Siapa yang boleh melihat detail pesanan:
     * staf/pemilik, pelanggan pemilik akun, atau browser yang sudah verifikasi (tamu).
     */
    private function canSeeOrder(Request $request, Order $order): bool
    {
        $user = $request->user();

        if ($user && $user->role !== 'pelanggan') {
            return true;
        }
        if ($user && $order->customer_id === $user->id) {
            return true;
        }

        return in_array($order->id, $request->session()->get('verified_orders', []), true);
    }
}
