<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Support\StoreHours;
use App\Support\PageCounter;
use App\Support\PrintCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class OrderController extends Controller
{
    /**
     * Daftar pesanan masuk + pencarian, filter status/metode/tanggal, urutan.
     */
    public function index(Request $request)
    {
        $query = Order::with('customer')->withCount('items');

        // 1. Cari invoice / nama pelanggan
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhere('guest_name', 'like', "%{$search}%")
                  ->orWhereHas('payments', fn ($p) => $p->where('reference', 'like', "%{$search}%"))
                  ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"));
            });
        }

        // 2. Filter status & metode pengambilan
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('method')) {
            $query->where('delivery_method', $request->input('method'));
        }
        if ($request->filled('payment')) {
            $query->where('payment_status', $request->input('payment'));
        }

        // 3. Filter tanggal
        if ($request->filled('date')) {
            $query->whereDate('created_at', $request->input('date'));
        }

        // 4. Urutan
        switch ($request->input('sort')) {
            case 'oldest':
                $query->oldest();
                break;
            case 'total_desc':
                $query->orderByDesc('total_amount');
                break;
            case 'total_asc':
                $query->orderBy('total_amount');
                break;
            default:
                $query->latest();
                break;
        }

        $orders = $query->paginate(10)->withQueryString();

        return view('admin.orders.index', compact('orders'));
    }

    /**
     * Detail pesanan + dokumen + tombol ubah status.
     */
    public function show(Order $order)
    {
        $order->load('customer', 'staff', 'items.product', 'items.printService', 'logs.user', 'payments.verifier', 'payments.voider');

        // Kirim nota lewat WA (tanpa API: membuka WhatsApp dengan nota siap kirim ke nomor pemesan)
        $waLink = null;
        if ($phone = $order->whatsapp_number) {
            $waLink = "https://wa.me/{$phone}?text=" . rawurlencode($order->whatsappInvoiceText());
        }

        return view('admin.orders.show', compact('order', 'waLink'));
    }

    /**
     * Struk siap cetak untuk printer thermal (?w=58 atau ?w=80, default 80 mm).
     */
    public function receipt(Request $request, Order $order)
    {
        return view('receipt', [
            'order'   => $order->load('items.product', 'items.printService', 'staff', 'customer', 'payments'),
            'width'   => $request->input('w') == 58 ? 58 : 80,
            'backUrl' => route('admin.orders.show', $order),
        ]);
    }

    /**
     * Ubah status pesanan HANYA ke langkah berikutnya sesuai alur.
     */
    public function updateStatus(Request $request, Order $order)
    {
        $next = $order->nextStatus();

        $request->validate([
            'status'             => 'required|in:' . implode(',', array_keys(Order::STATUSES)),
            'courier_info'       => 'nullable|string|max:255',
            'estimated_ready_at' => 'nullable|date|after:now',
        ], [
            'estimated_ready_at.date'  => 'Perkiraan jadi tidak valid.',
            'estimated_ready_at.after' => 'Perkiraan jadi harus setelah waktu sekarang.',
            'status.required'  => 'Status wajib dipilih.',
            'status.in'        => 'Status tidak valid.',
            'courier_info.max' => 'Info kurir maksimal 255 karakter.',
        ]);

        if ($request->status !== $next) {
            return back()->with('error', 'Perubahan status tidak sesuai alur. Status berikutnya seharusnya: '
                . (Order::STATUSES[$next] ?? 'tidak ada (pesanan sudah selesai)') . '.');
        }

        // Wajib bayar di muka → belum boleh diproses sebelum lunas (Norman: constraint)
        if ($next === 'diproses' && $order->isWaitingForPrepayment()) {
            return back()->with('error', 'Pesanan ini wajib dibayar di muka. Terima bukti bayar atau catat pembayaran di toko terlebih dahulu.');
        }

        // Tidak boleh selesai kalau uang belum lunas
        if ($next === 'selesai' && $order->balance > 0) {
            return back()->with('error', 'Masih kurang ' . rupiah($order->balance) . '. Catat pembayaran pelanggan terlebih dahulu.');
        }

        // Pesanan scan tidak boleh selesai sebelum hasilnya diunggah
        if ($next === 'selesai' && $order->items()->whereHas('printService', fn ($q) => $q->where('service_type', 'scan'))->whereNull('result_file')->exists()) {
            return back()->with('error', 'Unggah hasil scan terlebih dahulu sebelum menyelesaikan pesanan.');
        }

        // Di luar jam buka: tetap boleh (mis. lembur sebentar), tapi staf harus menyatakannya & tercatat
        $afterHours = ! StoreHours::isOpenAt(now());
        if ($afterHours && ! $request->boolean('after_hours')) {
            return back()->with('error', 'Toko sedang tutup (' . StoreHours::label() . '). Centang "Saya sedang bekerja di luar jam buka" jika memang perlu mengubah status sekarang.');
        }

        $order->update([
            'status'       => $next,
            'staff_id'     => $order->staff_id ?? $request->user()->id, // catat siapa yang menangani
            'courier_info' => $request->filled('courier_info') ? $request->courier_info : $order->courier_info,
            'completed_at' => $next === 'selesai' ? now() : $order->completed_at, // dasar setoran harian
            'estimated_ready_at' => $next === 'diproses' && $request->filled('estimated_ready_at')
                ? $request->estimated_ready_at
                : $order->estimated_ready_at,
        ]);
        $order->log("Status diubah menjadi {$order->status_label}" . ($afterHours ? ' (di luar jam buka)' : '') . '.'
            . ($next === 'diproses' && $order->estimated_ready_at ? ' Perkiraan jadi ' . $order->estimated_ready_at->translatedFormat('l j M, H.i') . '.' : ''), $request->user());

        // Kelebihan bayar (mis. barang dihapus setelah lunas) → kembalikan saat pesanan selesai
        if ($next === 'selesai' && $order->balance < 0) {
            $this->recordPayment($order, 'tunai', $order->balance, $request->user(), 'Kembalian kelebihan bayar');
        }

        return back()->with('success', "Status {$order->invoice_number} diubah menjadi \"{$order->status_label}\".");
    }

    /**
     * Staf mengunggah hasil scan → pelanggan bisa mengunduhnya dari halaman Cek Pesanan.
     * Jumlah halaman file dicek terhadap jumlah lembar yang dipesan.
     */
    public function uploadResult(Request $request, OrderItem $orderItem)
    {
        $request->validate([
            'result_file' => 'required|file|mimes:pdf,jpg,png,zip|max:20480',
        ], [
            'result_file.required' => 'Pilih file hasil scan.',
            'result_file.mimes'    => 'Format hasil scan harus PDF, JPG, PNG, atau ZIP.',
            'result_file.max'      => 'Ukuran file maksimal 20 MB.',
        ]);

        $file = $request->file('result_file');
        $order = $orderItem->order;
        $filePages = strtolower($file->getClientOriginalExtension()) === 'zip' ? null : PageCounter::count($file);

        // Jumlah halaman file tidak sama dengan pesanan → tahan, kecuali staf menyetujui penyesuaian tagihan
        if ($filePages && $filePages !== $orderItem->quantity) {
            if (! $request->boolean('adjust_quantity')) {
                return back()->with('scan_mismatch', [
                    'item'     => $orderItem->id,
                    'pages'    => $filePages,
                    'expected' => $orderItem->quantity,
                ])->with('error', "File berisi {$filePages} halaman, padahal pesanan {$orderItem->quantity} lembar. "
                    . 'Periksa apakah file-nya benar. Jika pelanggan memang membawa ' . $filePages
                    . ' lembar, unggah ulang dan centang "Sesuaikan tagihan".');
            }

            if (! $order->isOpen()) {
                return back()->with('error', 'Pesanan sudah selesai atau dibatalkan, tagihan tidak bisa disesuaikan.');
            }
            $this->correctService($orderItem, $filePages, 1, $request->user(), 'saat hasil scan diunggah');
        }

        // Ganti file lama jika diunggah ulang
        if ($orderItem->result_file) {
            Storage::disk('public')->delete($orderItem->result_file);
        }

        $orderItem->update(['result_file' => $file->store('scans', 'public')]);
        $order->log('Hasil scan diunggah' . ($filePages ? " ({$filePages} halaman)." : '.'), $request->user());

        return back()->with('success', 'Hasil scan diunggah. Pelanggan sudah bisa mengunduhnya di halaman Cek pesanan.');
    }

    /**
     * Batalkan pesanan (staf/pemilik). Stok barang dikembalikan, alasan wajib diisi.
     */
    public function cancel(Request $request, Order $order)
    {
        if (! $order->isOpen()) {
            return back()->with('error', 'Pesanan yang sudah selesai atau sudah dibatalkan tidak bisa dibatalkan.');
        }

        $request->validate([
            'cancel_reason' => 'required|string|min:5|max:255',
            'refund_method' => [\Illuminate\Validation\Rule::requiredIf($order->paid_amount > 0), 'nullable', 'in:tunai,transfer'],
        ], [
            'refund_method.required' => 'Pilih cara mengembalikan uang ke pemesan.',
            'refund_method.in'       => 'Cara pengembalian tidak valid.',
            'cancel_reason.required' => 'Tulis alasan pembatalan agar pelanggan tahu.',
            'cancel_reason.min'      => 'Alasan pembatalan terlalu singkat.',
            'cancel_reason.max'      => 'Alasan pembatalan maksimal 255 karakter.',
        ]);

        $paid = (float) $order->paid_amount;
        $order->cancel($request->cancel_reason, $request->user(), $paid > 0 ? $request->refund_method : null);

        $message = "Pesanan {$order->invoice_number} dibatalkan dan stok barang dikembalikan.";
        if ($paid > 0) {
            $message .= ' Kembalikan ' . rupiah($paid) . ($request->refund_method === 'tunai' ? ' tunai' : ' lewat transfer') . ' ke pemesan.';
        }

        return back()->with('success', $message);
    }

    /**
     * Ubah isi pesanan:
     *   - barang ATK  → ubah jumlah (mis. stok di rak ternyata kurang); stok ikut disesuaikan
     *   - jasa        → koreksi jumlah halaman/lembar/unit yang tadinya perkiraan pelanggan
     */
    public function updateItem(Request $request, OrderItem $orderItem)
    {
        $order = $orderItem->order;
        if (! $order->isEditable()) {
            return back()->with('error', 'Isi pesanan hanya bisa diubah saat status Menunggu atau Diproses.');
        }

        if ($orderItem->product_id) {
            $request->validate([
                'quantity' => 'required|integer|min:1|max:10000',
            ], [
                'quantity.required' => 'Jumlah wajib diisi.',
                'quantity.min'      => 'Jumlah minimal 1. Untuk barang yang habis, pakai tombol Hapus.',
            ]);

            DB::transaction(function () use ($request, $orderItem, $order) {
                $product = $orderItem->product()->lockForUpdate()->first();
                $diff = (int) $request->quantity - $orderItem->quantity; // + = ambil stok lagi, - = kembalikan

                if ($diff > 0 && $product->stock < $diff) {
                    throw ValidationException::withMessages(['quantity' => "Stok {$product->name} hanya tersisa {$product->stock}."]);
                }

                $product->decrement('stock', $diff);
                $old = $orderItem->quantity;
                $oldTotal = $order->total_amount;
                $orderItem->update(['quantity' => $request->quantity, 'subtotal' => $request->quantity * $orderItem->unit_price]);
                $order->recalculateTotal();
                $order->log("Jumlah {$product->name} diubah dari {$old} menjadi {$request->quantity}. Total "
                    . rupiah($oldTotal) . ' menjadi ' . rupiah($order->total_amount) . '.', $request->user());
            });

            return back()->with('success', 'Jumlah barang diperbarui dan total dihitung ulang.');
        }

        // Jasa: hanya yang jumlahnya berasal dari perkiraan pelanggan
        if (! $orderItem->isCorrectable()) {
            return back()->with('error', 'Jumlah halaman file PDF/gambar sudah dihitung sistem dan tidak perlu dikoreksi.');
        }

        $isFinishing = $orderItem->printService->service_type === 'finishing';
        $request->validate([
            'pages'  => [$isFinishing ? 'nullable' : 'required', 'integer', 'min:1', 'max:5000'],
            'copies' => 'required|integer|min:1|max:500',
        ], [
            'pages.required'  => 'Jumlah halaman/lembar sebenarnya wajib diisi.',
            'pages.min'       => 'Jumlah halaman minimal 1.',
            'copies.required' => 'Jumlah rangkap/unit wajib diisi.',
            'copies.min'      => 'Jumlah minimal 1.',
        ]);

        try {
            $this->correctService($orderItem, (int) ($request->pages ?? 1), (int) $request->copies, $request->user(), 'oleh staf');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['pages' => $e->getMessage()]);
        }

        return back()->with('success', 'Jumlah jasa dikoreksi dan total dihitung ulang.');
    }

    /**
     * Hapus barang/jasa dari pesanan (mis. barang ternyata habis di rak). Stok dikembalikan.
     */
    public function removeItem(Request $request, OrderItem $orderItem)
    {
        $order = $orderItem->order;
        if (! $order->isEditable()) {
            return back()->with('error', 'Isi pesanan hanya bisa diubah saat status Menunggu atau Diproses.');
        }
        if ($order->items()->count() <= 1) {
            return back()->with('error', 'Ini satu-satunya item di pesanan. Gunakan "Batalkan pesanan" saja.');
        }

        DB::transaction(function () use ($orderItem, $order, $request) {
            $orderItem->product?->increment('stock', $orderItem->quantity);
            $name = $orderItem->item_name;
            $oldTotal = $order->total_amount;
            $orderItem->delete();
            $order->recalculateTotal();
            $order->log("{$name} dihapus dari pesanan (tidak tersedia). Total " . rupiah($oldTotal)
                . ' menjadi ' . rupiah($order->total_amount) . '.', $request->user());
        });

        return back()->with('success', 'Item dihapus dan total dihitung ulang. Kabari pemesan lewat WhatsApp.');
    }

    /**
     * Hitung ulang satu item jasa dengan jumlah baru (harga grosir ikut menyesuaikan).
     */
    private function correctService(OrderItem $item, int $pages, int $copies, $user, string $context): void
    {
        $service = $item->printService()->with('priceTiers')->first();
        $order = $item->order;

        // Rentang halaman (print dari Word) dicek lagi terhadap jumlah halaman baru
        $selected = $item->page_range && $service->service_type === 'print'
            ? count(PrintCalculator::parsePageRange($item->page_range, $pages))
            : $pages;

        $quote = PrintCalculator::quote($service, $selected, $copies, (bool) $item->duplex);
        $old = ['qty' => $item->quantity, 'total' => $order->total_amount];

        DB::transaction(function () use ($item, $order, $service, $pages, $copies, $quote) {
            $item->update([
                'page_count' => $service->isPerSheet() ? $pages : null,
                'copies'     => $copies,
                'quantity'   => $quote['quantity'],
                'unit_price' => $quote['unit_price'],
                'subtotal'   => $quote['subtotal'],
            ]);
            $order->recalculateTotal();
        });

        $order->log("Jumlah {$service->service_name} disesuaikan {$context} dari {$old['qty']} menjadi "
            . "{$quote['quantity']} {$service->unit_label}. Total " . rupiah($old['total'])
            . ' menjadi ' . rupiah($order->fresh()->total_amount) . '.', $user);
    }

    /**
     * Staf mencatat pembayaran yang diterima langsung di toko / oleh kurir (tunai atau QRIS).
     */
    public function storePayment(Request $request, Order $order)
    {
        $nonCash = $request->input('method') !== 'tunai';
        $request->validate([
            'method'           => 'required|in:tunai,qris,transfer',
            'amount'           => 'required|numeric|min:1|max:' . max(1, $order->balance),
            'reference'        => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9 \-]+$/'],
            'confirm_received' => $nonCash ? 'accepted' : 'nullable',
        ], [
            'method.required'           => 'Pilih cara bayar.',
            'amount.required'           => 'Isi jumlah uang yang diterima.',
            'amount.min'                => 'Jumlah minimal Rp 1.',
            'amount.max'                => 'Jumlah melebihi sisa tagihan ' . rupiah($order->balance) . '.',
            'reference.regex'           => 'Nomor referensi hanya berisi huruf, angka, spasi, atau tanda hubung.',
            'confirm_received.accepted' => 'Cek dulu uangnya di aplikasi merchant / mutasi rekening, lalu centang konfirmasinya.',
        ]);

        if (! $order->isOpen() || $order->balance <= 0) {
            return back()->with('error', 'Pesanan ini tidak punya tagihan yang perlu dibayar.');
        }

        $reference = $nonCash && $request->filled('reference') ? trim($request->reference) : null;
        if ($duplicate = Payment::findDuplicateReference($reference)) {
            return back()->withInput()->withErrors([
                'reference' => "Nomor referensi ini sudah tercatat untuk pesanan {$duplicate->order->invoice_number}.",
            ]);
        }

        $this->recordPayment($order, $request->input('method'), (float) $request->amount, $request->user(), 'Dibayar di toko / ke kurir', $reference);

        return back()->with('success', 'Pembayaran ' . rupiah($request->amount) . ' dicatat.');
    }

    /**
     * Terima bukti bayar dari pelanggan.
     */
    public function acceptPayment(Request $request, Payment $payment)
    {
        if ($payment->status !== 'menunggu') {
            return back()->with('error', 'Bukti bayar ini sudah diperiksa.');
        }

        // Bukti bayar hanya gambar: staf wajib menyatakan sudah melihat uangnya masuk.
        if (! $request->boolean('confirm_received')) {
            return back()->with('error', 'Cek dulu uang ' . rupiah($payment->amount) . ' di aplikasi merchant / mutasi rekening, lalu centang konfirmasinya sebelum menekan Terima.');
        }

        if ($duplicate = Payment::findDuplicateReference($payment->reference, $payment->id)) {
            return back()->with('error', "Nomor referensi {$payment->reference} sudah dipakai untuk pesanan {$duplicate->order->invoice_number}. Tolak bukti ini atau cek ulang.");
        }

        $payment->update(['status' => 'diterima', 'verified_by' => $request->user()->id, 'verified_at' => now()]);
        $payment->order->syncPayment();
        $payment->order->log('Pembayaran ' . rupiah($payment->amount) . " via {$payment->method_label}"
            . ($payment->reference ? " (ref {$payment->reference})" : '') . ' diterima setelah dicek uang masuk.', $request->user());

        return back()->with('success', 'Pembayaran diterima. Pesanan sekarang bisa diproses.');
    }

    /**
     * Tolak bukti bayar (mis. nominal tidak sesuai, bukti buram). Pelanggan bisa unggah ulang.
     */
    public function rejectPayment(Request $request, Payment $payment)
    {
        $request->validate([
            'note' => 'required|string|min:5|max:255',
        ], [
            'note.required' => 'Tulis alasan penolakan agar pelanggan tahu apa yang harus diperbaiki.',
            'note.min'      => 'Alasan penolakan terlalu singkat.',
        ]);

        if ($payment->status !== 'menunggu') {
            return back()->with('error', 'Bukti bayar ini sudah diperiksa.');
        }

        $payment->update(['status' => 'ditolak', 'note' => $request->note, 'verified_by' => $request->user()->id, 'verified_at' => now()]);
        $payment->order->syncPayment();
        $payment->order->log("Bukti bayar ditolak: {$request->note}", $request->user());

        return back()->with('success', 'Bukti bayar ditolak. Pelanggan bisa mengunggah ulang.');
    }

    /**
     * Batalkan pembayaran yang sudah diterima (salah tekan Terima, salah nominal/metode, uang ternyata tidak masuk).
     * Barisnya tetap disimpan dengan status "dibatalkan" supaya ada jejak di riwayat dan laporan harian.
     */
    public function voidPayment(Request $request, Payment $payment)
    {
        $request->validate([
            'void_reason' => 'required|string|min:5|max:255',
        ], [
            'void_reason.required' => 'Tulis alasan membatalkan pembayaran.',
            'void_reason.min'      => 'Alasan terlalu singkat.',
        ]);

        if ($blocked = $payment->voidBlockedReason($request->user())) {
            return back()->with('error', $blocked);
        }

        DB::transaction(function () use ($payment, $request) {
            $payment->update([
                'status'      => 'dibatalkan',
                'void_reason' => $request->void_reason,
                'voided_by'   => $request->user()->id,
                'voided_at'   => now(),
            ]);
            $payment->order->syncPayment();
            $payment->order->log('Pembayaran ' . rupiah($payment->amount) . " via {$payment->method_label} dibatalkan: {$request->void_reason}", $request->user());
        });

        $order = $payment->order->fresh();
        $hint = $order->balance > 0 ? ' Sisa tagihan sekarang ' . rupiah($order->balance) . '.' : '';

        return back()->with('success', 'Pembayaran dibatalkan.' . $hint);
    }

    /**
     * Lihat file bukti bayar (staf/pemilik).
     */
    public function paymentProof(Payment $payment)
    {
        abort_unless($payment->proof_file && Storage::disk('public')->exists($payment->proof_file), 404);

        return Storage::disk('public')->response($payment->proof_file);
    }

    /** Simpan pembayaran yang langsung diterima staf (tunai/QRIS di toko, atau kembalian). */
    private function recordPayment(Order $order, string $method, float $amount, $user, string $note, ?string $reference = null): void
    {
        $order->payments()->create([
            'method' => $method, 'amount' => $amount, 'status' => 'diterima',
            'note' => $note, 'verified_by' => $user->id, 'verified_at' => now(),
            'reference' => $reference, 'reference_key' => Payment::referenceKey($reference),
        ]);
        $order->syncPayment();
        $order->log(($amount < 0 ? 'Kembalian ' . rupiah(-$amount) : 'Pembayaran ' . rupiah($amount))
            . ' via ' . (Payment::METHODS[$method] ?? $method) . ($reference ? " (ref {$reference})" : '') . " dicatat ({$note}).", $user);
    }

    /**
     * Unduh file dokumen cetak yang diunggah pelanggan.
     */
    public function downloadDocument(OrderItem $orderItem)
    {
        if (! $orderItem->document_file || ! Storage::disk('public')->exists($orderItem->document_file)) {
            return back()->with('error', 'File dokumen tidak ditemukan di server.');
        }

        $invoice = $orderItem->order->invoice_number;
        $extension = pathinfo($orderItem->document_file, PATHINFO_EXTENSION);

        return Storage::disk('public')->download(
            $orderItem->document_file,
            "{$invoice}_item{$orderItem->id}.{$extension}"
        );
    }
}
