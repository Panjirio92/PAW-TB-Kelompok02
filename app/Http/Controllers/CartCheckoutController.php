<?php

namespace App\Http\Controllers;

use App\Rules\PersonName;
use App\Models\Order;
use App\Models\PrintService;
use App\Models\Product;
use App\Support\PageCounter;
use App\Support\PrintCalculator;
use App\Support\ShippingCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Keranjang disimpan di SESSION dengan bentuk:
 *   'cart' => [
 *      'p3'     => ['type' => 'product', 'id' => 3, 'qty' => 2],
 *      's_ab12' => ['type' => 'service', 'id' => 1, 'pages' => 9, 'page_count' => 12, 'page_range' => '1-5, 8-11',
 *                   'copies' => 3, 'duplex' => true, 'file' => 'documents/x.pdf', 'file_name' => 'tugas.pdf'],
 *   ]
 * Harga TIDAK disimpan di session; selalu dihitung ulang dari database (PrintCalculator).
 */
class CartCheckoutController extends Controller
{
    /**
     * Halaman keranjang.
     */
    public function index()
    {
        $items = $this->cartItems();
        $itemsTotal = $items->sum('subtotal');

        return view('front.cart', compact('items', 'itemsTotal'));
    }

    /**
     * Tambah produk ATK ke keranjang.
     */
    public function addProduct(Request $request, Product $product)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1',
        ], [
            'quantity.required' => 'Jumlah wajib diisi.',
            'quantity.integer'  => 'Jumlah harus berupa angka.',
            'quantity.min'      => 'Jumlah minimal 1.',
        ]);

        $cart = session('cart', []);
        $key = 'p' . $product->id;
        $inCart = (int) ($cart[$key]['qty'] ?? 0);
        $newQty = $inCart + (int) $request->quantity;

        // Validasi stok: isi keranjang + tambahan tidak boleh melebihi stok
        if ($newQty > $product->stock) {
            $canAdd = max(0, $product->stock - $inCart);
            $message = $inCart > 0
                ? "Di keranjang sudah ada {$inCart} {$product->unit} {$product->name}, stok {$product->stock} {$product->unit}. "
                    . ($canAdd > 0 ? "Yang masih bisa ditambah: {$canAdd} {$product->unit}." : 'Semua stok sudah ada di keranjang.')
                : "Stok {$product->name} tidak cukup. Tersisa {$product->stock} {$product->unit}.";

            return back()->with('error', $message);
        }

        $cart[$key] = ['type' => 'product', 'id' => $product->id, 'qty' => $newQty];
        session(['cart' => $cart]);

        return back()->with('success', "{$product->name} ditambahkan ke keranjang.");
    }

    /**
     * Tambah jasa cetak. Cara hitung tergantung service_type:
     *   print     → unggah file, jumlah halaman dibaca otomatis, boleh pilih rentang halaman
     *   fotokopi  → isi jumlah halaman dokumen asli
     *   scan      → isi jumlah lembar yang di-scan
     *   finishing → isi jumlah unit (copies)
     */
    public function addService(Request $request, PrintService $printService)
    {
        $type = $printService->service_type;
        $maxKb = config('yucopy.upload_max_kb');

        $request->validate([
            'document'     => [Rule::requiredIf($type === 'print'), 'nullable', 'file', 'mimes:pdf,doc,docx,jpg,png', "max:{$maxKb}"],
            'page_mode'    => 'nullable|in:all,range',
            'page_range'   => 'nullable|required_if:page_mode,range|string|max:100',
            'manual_pages' => 'nullable|integer|min:1|max:2000',
            'pages'        => [Rule::requiredIf(in_array($type, ['fotokopi', 'scan'])), 'nullable', 'integer', 'min:1', 'max:2000'],
            'copies'       => 'required|integer|min:1|max:500',
            'duplex'       => 'nullable|boolean',
        ], [
            'document.required'      => 'File dokumen wajib diunggah untuk layanan print.',
            'document.mimes'         => 'Format file harus PDF, DOC, DOCX, JPG, atau PNG.',
            'document.max'           => 'Ukuran file maksimal ' . ($maxKb / 1024) . ' MB.',
            'page_range.required_if' => 'Isi halaman yang ingin dicetak, contoh: 1-5, 8.',
            'manual_pages.integer'   => 'Jumlah halaman harus berupa angka.',
            'pages.required'         => $type === 'scan' ? 'Jumlah lembar yang di-scan wajib diisi.' : 'Jumlah halaman dokumen asli wajib diisi.',
            'pages.min'              => 'Jumlah halaman minimal 1.',
            'copies.required'        => $printService->isPerSheet() ? 'Jumlah rangkap wajib diisi.' : 'Jumlah wajib diisi.',
            'copies.min'             => 'Jumlah minimal 1.',
            'copies.max'             => 'Jumlah maksimal 500.',
        ]);

        $item = [
            'type'       => 'service',
            'id'         => $printService->id,
            'copies'     => (int) $request->copies,
            'duplex'     => $request->boolean('duplex') && $printService->supportsDuplex(),
            'page_count' => null,
            'page_range' => null,
            'pages'      => 1,
        ];

        if ($type === 'print') {
            $file = $request->file('document');

            // 1. Baca jumlah halaman file
            $pageCount = PageCounter::count($file);
            if (! PageCounter::isExact($file) && $request->filled('manual_pages')) {
                $pageCount = (int) $request->manual_pages; // DOC/DOCX: pakai angka dari pelanggan
            }
            if (! $pageCount) {
                throw ValidationException::withMessages([
                    'manual_pages' => 'Jumlah halaman file ini tidak bisa dibaca otomatis. Isi jumlah halamannya, atau unggah versi PDF.',
                ]);
            }

            // 2. Rentang halaman (opsional)
            $item['page_count'] = $pageCount;
            $item['pages'] = $pageCount;
            if ($request->input('page_mode') === 'range') {
                try {
                    $selected = PrintCalculator::parsePageRange($request->page_range, $pageCount);
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['page_range' => $e->getMessage()]);
                }
                $item['pages'] = count($selected);
                $item['page_range'] = preg_replace('/\s*,\s*/', ', ', trim($request->page_range));
            }

            // 3. Simpan file ke storage/app/public/documents (setelah semua validasi lolos)
            $item['file'] = $file->store('documents', 'public');
            $item['file_name'] = $file->getClientOriginalName();
        } elseif (in_array($type, ['fotokopi', 'scan'])) {
            $item['page_count'] = (int) $request->pages;
            $item['pages'] = (int) $request->pages;
            if ($type === 'scan') {
                $item['copies'] = 1; // scan: 1 file hasil
            }
        }

        $cart = session('cart', []);
        $cart['s_' . Str::random(8)] = $item; // tiap pesanan jasa = baris terpisah
        session(['cart' => $cart]);

        $quote = PrintCalculator::quote($printService->load('priceTiers'), $item['pages'], $item['copies'], $item['duplex']);
        $detected = $type === 'print' ? "{$item['page_count']} halaman terdeteksi · " : '';

        return redirect()->route('cart.index')->with('success',
            "{$printService->service_name} ditambahkan: {$detected}{$quote['quantity']} {$printService->unit_label} × "
            . rupiah($quote['unit_price']) . ' = ' . rupiah($quote['subtotal']) . '.');
    }

    /**
     * Ubah jumlah item: produk → jumlah barang, jasa → rangkap/unit.
     */
    public function update(Request $request, string $key)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1|max:500',
        ], [
            'quantity.required' => 'Jumlah wajib diisi.',
            'quantity.min'      => 'Jumlah minimal 1.',
            'quantity.max'      => 'Jumlah maksimal 500.',
        ]);

        $cart = session('cart', []);
        abort_unless(isset($cart[$key]), 404);

        if ($cart[$key]['type'] === 'product') {
            $product = Product::findOrFail($cart[$key]['id']);
            if ($request->quantity > $product->stock) {
                return back()->with('error', "Stok {$product->name} hanya {$product->stock} {$product->unit}.");
            }
            $cart[$key]['qty'] = (int) $request->quantity;
        } else {
            $cart[$key]['copies'] = (int) $request->quantity;
        }

        session(['cart' => $cart]);

        return back()->with('success', 'Jumlah diperbarui.');
    }

    /**
     * Hapus item dari keranjang (beserta file unggahannya).
     */
    public function remove(string $key)
    {
        $cart = session('cart', []);

        if (isset($cart[$key])) {
            if (! empty($cart[$key]['file'])) {
                Storage::disk('public')->delete($cart[$key]['file']);
            }
            unset($cart[$key]);
            session(['cart' => $cart]);
        }

        return back()->with('success', 'Item dihapus dari keranjang.');
    }

    /**
     * Halaman checkout (pilih pickup / delivery + titik di peta).
     */
    public function checkout()
    {
        $items = $this->cartItems();

        if ($items->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Keranjang masih kosong.');
        }

        $itemsTotal = $items->sum('subtotal');
        $store = config('yucopy.store');
        $shipping = config('yucopy.shipping');

        // Jasa cetak besar wajib dibayar di muka (aturan sama dengan placeOrder)
        $requiresPrepayment = $items->where('type', 'service')->sum('subtotal') >= config('yucopy.payment.prepay_min_service');
        $storeOpen = \App\Support\StoreHours::isOpenAt(now());
        $nextOpening = \App\Support\StoreHours::nextOpening(now());

        return view('front.checkout', compact('items', 'itemsTotal', 'store', 'shipping', 'requiresPrepayment', 'storeOpen', 'nextOpening'));
    }

    /**
     * Simpan pesanan: hitung total + ongkir jarak, kurangi stok, kosongkan keranjang.
     */
    public function placeOrder(Request $request)
    {
        $isDelivery = $request->input('delivery_method') === 'delivery';
        $isGuest = $request->user() === null;

        // Rapikan nomor WA tamu: buang spasi, strip, +
        if ($request->filled('guest_phone')) {
            $request->merge(['guest_phone' => preg_replace('/\D/', '', $request->guest_phone)]);
        }

        $validated = $request->validate([
            // Tamu wajib isi nama & nomor WA (untuk dihubungi & verifikasi Cek Pesanan)
            'guest_name'        => [Rule::requiredIf($isGuest), 'nullable', 'string', 'max:100', new PersonName],
            'guest_phone'       => [Rule::requiredIf($isGuest), 'nullable', 'regex:/^(62|0)8\d{7,11}$/'],
            'delivery_method'   => 'required|in:pickup,delivery',
            'delivery_lat'      => 'nullable|required_with:delivery_lng|numeric|between:-90,90',
            'delivery_lng'      => 'nullable|required_with:delivery_lat|numeric|between:-180,180',
            // Alamat teks wajib HANYA jika delivery tanpa titik peta (mis. peta gagal dimuat saat offline)
            'delivery_address'  => [Rule::requiredIf($isDelivery && ! $request->filled('delivery_lat')), 'nullable', 'string', 'max:500'],
            'delivery_landmark' => 'nullable|string|max:255',
            'notes'             => 'nullable|string|max:500',
        ], [
            'guest_name.required'       => 'Nama pemesan wajib diisi.',
            'guest_phone.required'      => 'Nomor WhatsApp wajib diisi agar toko bisa menghubungi Anda.',
            'guest_phone.regex'         => 'Nomor WhatsApp tidak valid. Contoh: 0812 3456 7890.',
            'delivery_method.required'  => 'Pilih metode pengambilan.',
            'delivery_method.in'        => 'Metode pengambilan tidak valid.',
            'delivery_lat.numeric'      => 'Titik lokasi tidak valid, pilih ulang di peta.',
            'delivery_lat.between'      => 'Titik lokasi tidak valid, pilih ulang di peta.',
            'delivery_lng.between'      => 'Titik lokasi tidak valid, pilih ulang di peta.',
            'delivery_address.required' => 'Tandai lokasi di peta, atau isi alamat jika peta tidak muncul.',
            'delivery_address.max'      => 'Alamat maksimal 500 karakter.',
            'delivery_landmark.max'     => 'Patokan maksimal 255 karakter.',
            'notes.max'                 => 'Catatan maksimal 500 karakter.',
        ]);

        // Hitung jarak & ongkir di server (angka dari browser hanya pratinjau)
        $distance = null;
        if ($isDelivery && $request->filled('delivery_lat')) {
            $distance = ShippingCalculator::distanceFromStore((float) $validated['delivery_lat'], (float) $validated['delivery_lng']);

            if (! ShippingCalculator::isWithinRange($distance)) {
                throw ValidationException::withMessages([
                    'delivery_lat' => "Lokasi di luar jangkauan antar (maks. " . config('yucopy.shipping.max_km') . " km, jarak Anda {$distance} km). Pilih ambil di toko.",
                ]);
            }
        }
        $shippingCost = $isDelivery ? ShippingCalculator::cost($distance) : 0;

        $cart = session('cart', []);
        if (empty($cart)) {
            return redirect()->route('cart.index')->with('error', 'Keranjang masih kosong.');
        }

        $order = DB::transaction(function () use ($cart, $validated, $request, $isDelivery, $isGuest, $distance, $shippingCost) {
            $rows = [];

            foreach ($cart as $item) {
                if ($item['type'] === 'product') {
                    // Kunci baris produk agar stok tidak bentrok dengan transaksi lain
                    $product = Product::lockForUpdate()->find($item['id']);

                    if (! $product || $product->stock < $item['qty']) {
                        $sisa = $product?->stock ?? 0;
                        throw ValidationException::withMessages([
                            'cart' => 'Stok ' . ($product->name ?? 'produk') . " tidak cukup (tersisa {$sisa}). Ubah jumlah di keranjang.",
                        ]);
                    }

                    // Pengurangan stok otomatis
                    $product->decrement('stock', $item['qty']);

                    $rows[] = [
                        'product_id' => $product->id,
                        'quantity'   => $item['qty'],
                        'unit_price' => $product->price,
                        'subtotal'   => $item['qty'] * $product->price,
                    ];
                } else {
                    $service = PrintService::with('priceTiers')->findOrFail($item['id']);
                    $quote = PrintCalculator::quote($service, $item['pages'], $item['copies'], $item['duplex']);

                    $rows[] = [
                        'print_service_id' => $service->id,
                        'quantity'         => $quote['quantity'],   // lembar / unit yang ditagih
                        'page_count'       => $item['page_count'],
                        'page_range'       => $item['page_range'],
                        'copies'           => $item['copies'],
                        'duplex'           => $quote['duplex'],
                        'unit_price'       => $quote['unit_price'], // sudah harga grosir jika memenuhi
                        'subtotal'         => $quote['subtotal'],
                        'document_file'    => $item['file'] ?? null,
                    ];
                }
            }

            $itemsTotal = array_sum(array_column($rows, 'subtotal'));
            $servicesTotal = array_sum(array_column(array_filter($rows, fn ($r) => isset($r['print_service_id'])), 'subtotal'));

            $order = Order::create([
                'invoice_number'       => Order::generateInvoiceNumber(),
                'customer_id'          => $request->user()?->id,
                'guest_name'           => $isGuest ? $validated['guest_name'] : null,
                'guest_phone'          => $isGuest ? $validated['guest_phone'] : null,
                'delivery_method'      => $validated['delivery_method'],
                'delivery_address'     => $isDelivery ? ($validated['delivery_address'] ?? null) : null,
                'delivery_lat'         => $isDelivery ? ($validated['delivery_lat'] ?? null) : null,
                'delivery_lng'         => $isDelivery ? ($validated['delivery_lng'] ?? null) : null,
                'delivery_landmark'    => $isDelivery ? ($validated['delivery_landmark'] ?? null) : null,
                'delivery_distance_km' => $distance,
                'shipping_cost'        => $shippingCost,
                'total_amount'         => $itemsTotal + $shippingCost,
                // Jasa cetak senilai ≥ batas → wajib bayar sebelum diproses (cegah pesanan fiktif)
                'requires_prepayment'  => $servicesTotal >= config('yucopy.payment.prepay_min_service'),
                'status'               => 'menunggu',
                'notes'                => $validated['notes'] ?? null,
            ]);

            $order->items()->createMany($rows);

            return $order;
        });

        session()->forget('cart');

        // Browser ini boleh melihat detail pesanannya tanpa verifikasi ulang
        session()->push('verified_orders', $order->id);

        $message = "Pesanan {$order->invoice_number} berhasil dibuat. Simpan nomor invoice untuk cek status.";
        if ($order->requires_prepayment) {
            $message .= ' Pesanan ini wajib dibayar dulu: bayar lewat QRIS atau transfer, lalu unggah buktinya di bawah.';
        }

        return redirect()->route('tracking', ['invoice' => $order->invoice_number])->with('success', $message);
    }

    /**
     * Ubah isi session cart menjadi koleksi lengkap (model, harga, subtotal).
     * Item yang datanya sudah dihapus dari database otomatis dibuang.
     */
    private function cartItems(): Collection
    {
        $cart = session('cart', []);
        $products = Product::whereIn('id', collect($cart)->where('type', 'product')->pluck('id'))->get()->keyBy('id');
        $services = PrintService::with('priceTiers')
            ->whereIn('id', collect($cart)->where('type', 'service')->pluck('id'))->get()->keyBy('id');

        return collect($cart)->map(function ($item, $key) use ($products, $services) {
            if ($item['type'] === 'product') {
                $product = $products->get($item['id']);
                if (! $product) {
                    return null;
                }

                return (object) [
                    'key'      => $key,
                    'type'     => 'product',
                    'name'     => $product->name,
                    'detail'   => "Stok tersedia: {$product->stock}",
                    'qty'      => $item['qty'],
                    'qtyLabel' => 'Jumlah',
                    'editable' => true,
                    'billed'   => "{$item['qty']} {$product->unit}",
                    'price'    => (float) $product->price,
                    'subtotal' => $item['qty'] * (float) $product->price,
                    'file_name' => null,
                ];
            }

            $service = $services->get($item['id']);
            if (! $service) {
                return null;
            }

            $quote = PrintCalculator::quote($service, $item['pages'], $item['copies'], $item['duplex']);

            // Ringkasan instruksi cetak
            $detail = [];
            if ($item['page_count'] && $service->service_type === 'print') {
                $detail[] = $item['page_range'] ? "Hal. {$item['page_range']} dari {$item['page_count']}" : "Semua {$item['page_count']} halaman";
            } elseif ($item['page_count']) {
                $detail[] = $service->service_type === 'scan' ? "{$item['page_count']} lembar di-scan" : "{$item['page_count']} halaman asli";
            }
            if ($quote['duplex']) {
                $detail[] = 'bolak-balik';
            }

            return (object) [
                'key'       => $key,
                'type'      => 'service',
                'name'      => "{$service->service_name} ({$service->paper_size})",
                'detail'    => implode(' · ', $detail),
                'qty'       => $item['copies'],
                'qtyLabel'  => $service->isPerSheet() ? 'Rangkap' : 'Jumlah',
                'editable'  => $service->service_type !== 'scan',
                'billed'    => "{$quote['quantity']} {$service->unit_label}",
                'price'     => $quote['unit_price'],
                'subtotal'  => $quote['subtotal'],
                'file_name' => $item['file_name'] ?? null,
            ];
        })->filter()->values();
    }
}
