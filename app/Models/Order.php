<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    /** Ongkir dasar delivery (≤ 2 km). Tarif lengkap ada di config/yucopy.php. */
    public const SHIPPING_COST = 5000;

    public const STATUSES = [
        'menunggu'       => 'Menunggu',
        'diproses'       => 'Diproses',
        'siap_diambil'   => 'Siap Diambil',
        'sedang_diantar' => 'Sedang Diantar',
        'selesai'        => 'Selesai',
        'dibatalkan'     => 'Dibatalkan',
    ];

    /** Status yang belum final (masih boleh diubah / dibatalkan). */
    public const OPEN_STATUSES = ['menunggu', 'diproses', 'siap_diambil', 'sedang_diantar'];

    protected $fillable = [
        'invoice_number', 'customer_id', 'guest_name', 'guest_phone', 'staff_id', 'delivery_method',
        'delivery_address', 'delivery_lat', 'delivery_lng', 'delivery_landmark', 'delivery_distance_km',
        'courier_info', 'shipping_cost', 'total_amount', 'status', 'notes',
        'cancel_reason', 'cancelled_at', 'completed_at', 'estimated_ready_at',
        'requires_prepayment', 'paid_amount', 'payment_status',
    ];

    public const PAYMENT_STATUSES = [
        'belum_bayar'         => 'Belum bayar',
        'menunggu_verifikasi' => 'Bukti bayar sedang dicek',
        'kurang_bayar'        => 'Kurang bayar',
        'lunas'               => 'Lunas',
    ];

    protected function casts(): array
    {
        return [
            'shipping_cost'        => 'decimal:2',
            'total_amount'         => 'decimal:2',
            'delivery_lat'         => 'float',
            'delivery_lng'         => 'float',
            'delivery_distance_km' => 'float',
            'cancelled_at'         => 'datetime',
            'completed_at'         => 'datetime',
            'estimated_ready_at'   => 'datetime',
            'requires_prepayment'  => 'boolean',
            'paid_amount'          => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    /** Sisa yang harus dibayar (negatif = kelebihan bayar, harus dikembalikan). */
    public function getBalanceAttribute(): float
    {
        return (float) $this->total_amount - (float) $this->paid_amount;
    }

    public function getPaymentLabelAttribute(): string
    {
        // Pesanan batal yang sempat dibayar: uangnya sudah dikembalikan, bukan "belum bayar"
        if ($this->status === 'dibatalkan' && $this->payments->where('status', 'diterima')->where('amount', '<', 0)->isNotEmpty()) {
            return 'Dana dikembalikan';
        }
        if ($this->status === 'dibatalkan' && (float) $this->paid_amount == 0.0) {
            return 'Tidak ada tagihan';
        }

        return self::PAYMENT_STATUSES[$this->payment_status] ?? $this->payment_status;
    }

    /** Ada bukti bayar yang belum dicek staf? */
    public function hasPendingPayment(): bool
    {
        return $this->payments()->where('status', 'menunggu')->exists();
    }

    /** Pelanggan boleh mengunggah bukti bayar? */
    public function canUploadPayment(): bool
    {
        return $this->isOpen() && $this->balance > 0 && ! $this->hasPendingPayment();
    }

    /** Pesanan wajib bayar di muka & belum lunas → staf belum boleh memproses. */
    public function isWaitingForPrepayment(): bool
    {
        return $this->requires_prepayment && $this->payment_status !== 'lunas';
    }

    /**
     * Hitung ulang paid_amount & payment_status dari tabel payments.
     * Dipanggil setiap ada pembayaran diterima/ditolak, koreksi total, atau pembatalan.
     */
    public function syncPayment(): void
    {
        $paid = (float) $this->payments()->where('status', 'diterima')->sum('amount');
        $pending = $this->payments()->where('status', 'menunggu')->exists();
        $total = (float) $this->total_amount;

        $status = match (true) {
            $total > 0 && $paid >= $total => 'lunas',
            $pending                      => 'menunggu_verifikasi',
            $paid > 0                     => 'kurang_bayar',
            default                       => 'belum_bayar',
        };

        $this->update(['paid_amount' => $paid, 'payment_status' => $status]);
    }

    /**
     * Batalkan pesanan: kembalikan stok, catat pengembalian dana jika sudah dibayar.
     * Dipakai oleh staf/pemilik (OrderController) dan oleh pemesan sendiri (HomeController).
     */
    public function cancel(string $reason, ?User $by = null, ?string $refundMethod = null): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($reason, $by, $refundMethod) {
            foreach ($this->items()->whereNotNull('product_id')->get() as $item) {
                $item->product?->increment('stock', $item->quantity);
            }

            // Bukti bayar yang belum dicek → ditolak otomatis; uang yang sudah diterima → dicatat dikembalikan
            $this->payments()->where('status', 'menunggu')->update(['status' => 'ditolak', 'note' => 'Pesanan dibatalkan']);
            $paid = (float) $this->payments()->where('status', 'diterima')->sum('amount');
            $method = null;
            if ($paid > 0) {
                $method = $refundMethod ?? $this->payments()->where('status', 'diterima')->where('amount', '>', 0)->latest('id')->value('method') ?? 'tunai';
                $this->payments()->create([
                    'method' => $method, 'amount' => -$paid, 'status' => 'diterima',
                    'note' => 'Pengembalian dana karena pesanan dibatalkan', 'verified_by' => $by?->id, 'verified_at' => now(),
                ]);
            }

            $this->update([
                'status'        => 'dibatalkan',
                'cancel_reason' => $reason,
                'cancelled_at'  => now(),
                'staff_id'      => $this->staff_id ?? ($by && $by->role !== 'pelanggan' ? $by->id : null),
            ]);
            $this->syncPayment();
            $this->log('Pesanan dibatalkan' . ($by && $by->role !== 'pelanggan' ? '' : ' oleh pemesan') . ". Alasan: {$reason}"
                . ($paid > 0 ? ' Dana ' . rupiah($paid) . ' dikembalikan via ' . (Payment::METHODS[$method] ?? $method) . '.' : ''), $by);
        });
    }

    /** Riwayat perubahan, terbaru di atas. */
    public function logs(): HasMany
    {
        return $this->hasMany(OrderLog::class)->latest('id');
    }

    /** Catat perubahan pesanan. */
    public function log(string $message, ?User $user = null): void
    {
        $this->logs()->create(['message' => $message, 'user_id' => $user?->id]);
    }

    /** Pesanan yang dihitung sebagai pendapatan (bukan yang dibatalkan). */
    public function scopeCounted($query)
    {
        return $query->where('status', '!=', 'dibatalkan');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /**
     * Isi pesanan (jumlah, hapus barang) hanya boleh diubah sebelum
     * pesanan siap diambil / diantar, supaya yang diterima pelanggan sama dengan nota.
     */
    public function isEditable(): bool
    {
        return in_array($this->status, ['menunggu', 'diproses'], true);
    }

    /** Hitung ulang total setelah isi pesanan diubah. */
    public function recalculateTotal(): void
    {
        $this->update(['total_amount' => $this->items()->sum('subtotal') + $this->shipping_cost]);
        $this->syncPayment(); // total berubah → status bayar bisa jadi kurang/lebih
    }

    /** Membuat nomor invoice berikutnya: YC-YYYYMMDD-XXX (reset tiap hari). */
    public static function generateInvoiceNumber(): string
    {
        $prefix = 'YC-' . now()->format('Ymd') . '-';

        $last = static::where('invoice_number', 'like', $prefix . '%')
            ->orderByDesc('invoice_number')
            ->value('invoice_number');

        $next = $last ? ((int) substr($last, -3)) + 1 : 1;

        return $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Status berikutnya sesuai alur:
     * menunggu → diproses → siap_diambil (pickup) / sedang_diantar (delivery) → selesai
     */
    public function nextStatus(): ?string
    {
        return match ($this->status) {
            'menunggu'                       => 'diproses',
            'diproses'                       => $this->delivery_method === 'delivery' ? 'sedang_diantar' : 'siap_diambil',
            'siap_diambil', 'sedang_diantar' => 'selesai',
            default                          => null, // selesai / dibatalkan → tidak ada langkah lagi
        };
    }

    /** Urutan langkah status untuk ditampilkan sebagai timeline. */
    public function statusSteps(): array
    {
        $middle = $this->delivery_method === 'delivery' ? 'sedang_diantar' : 'siap_diambil';

        return ['menunggu', 'diproses', $middle, 'selesai'];
    }

    /** Pesanan dibuat tanpa akun? */
    public function isGuest(): bool
    {
        return $this->customer_id === null && $this->guest_name !== null;
    }

    /** Nama pemesan: dari akun, atau dari isian tamu. */
    public function getContactNameAttribute(): string
    {
        return $this->customer->name ?? $this->guest_name ?? '(akun dihapus)';
    }

    public function getContactPhoneAttribute(): ?string
    {
        return $this->customer->phone ?? $this->guest_phone;
    }

    /**
     * Isi nota untuk dikirim ke pemesan lewat WhatsApp (format teks WA: *tebal*, _miring_).
     * Dipakai tombol "Kirim nota lewat WhatsApp" di detail pesanan, tanpa API berbayar.
     */
    public function whatsappInvoiceText(): string
    {
        $this->loadMissing('items.product', 'items.printService', 'payments');
        $store = config('yucopy.store');
        $pay = config('yucopy.payment');
        $rp = fn ($v) => 'Rp' . number_format((float) $v, 0, ',', '.');

        $lines = [
            "Halo {$this->contact_name}, berikut nota pesanan Anda di *{$store['name']}*.",
            '',
            "*No. {$this->invoice_number}*",
            'Tanggal: ' . $this->created_at->format('d/m/Y H:i'),
            $this->delivery_method === 'delivery'
                ? 'Diantar' . ($this->delivery_landmark ? " (patokan: {$this->delivery_landmark})" : '')
                : 'Ambil di toko',
            '',
        ];

        foreach ($this->items as $item) {
            $lines[] = "• {$item->item_name}";
            if ($item->print_summary) {
                $lines[] = "  _{$item->print_summary}_";
            }
            $lines[] = "  {$item->quantity} x {$rp($item->unit_price)} = {$rp($item->subtotal)}";
        }

        $lines[] = '';
        if ((float) $this->shipping_cost > 0) {
            $lines[] = 'Ongkir: ' . $rp($this->shipping_cost);
        }
        $lines[] = '*Total: ' . $rp($this->total_amount) . '*';

        if ($this->status === 'dibatalkan') {
            $lines[] = '';
            $lines[] = "Status: *Dibatalkan*. Alasan: {$this->cancel_reason}";
            $refund = $this->payments->where('status', 'diterima')->where('amount', '<', 0)->sortByDesc('id')->first();
            if ($refund) {
                $lines[] = 'Uang ' . $rp(abs($refund->amount)) . ' dikembalikan ' . ($refund->method === 'tunai' ? 'secara tunai.' : 'lewat transfer.');
            }
        } else {
            if ((float) $this->paid_amount > 0) {
                $lines[] = 'Sudah dibayar: ' . $rp($this->paid_amount);
            }
            if ($this->balance > 0) {
                $lines[] = '*Sisa tagihan: ' . $rp($this->balance) . '*';
            }
            $lines[] = '';
            $lines[] = "Status: *{$this->status_label}*" . ($this->payment_status === 'lunas' ? ' (lunas)' : '');
            if ($this->status === 'diproses' && $this->estimated_ready_at) {
                $lines[] = 'Perkiraan jadi: ' . $this->estimated_ready_at->translatedFormat('l, j M H.i');
            }

            if ($this->isOpen() && $this->balance > 0 && $this->payments->where('status', 'menunggu')->isNotEmpty()) {
                $lines[] = '';
                $lines[] = 'Bukti bayar Anda sudah kami terima dan sedang dicek.';
            } elseif ($this->isOpen() && $this->balance > 0) {
                $lines[] = '';
                $lines[] = $this->isWaitingForPrepayment()
                    ? 'Pesanan ini *wajib dibayar dulu* sebelum dikerjakan.'
                    : 'Bisa bayar sekarang, atau saat ' . ($this->delivery_method === 'delivery' ? 'pesanan tiba.' : 'mengambil di toko.');
                $lines[] = "Transfer: {$pay['bank_name']} {$pay['bank_account']} a.n. {$pay['bank_holder']} (tulis {$this->invoice_number} di berita transfer), atau QRIS di halaman Cek pesanan.";
                $lines[] = 'Setelah membayar, unggah bukti bayar di halaman Cek pesanan.';
            }
        }

        $lines[] = '';
        $lines[] = 'Cek pesanan: ' . route('tracking', ['invoice' => $this->invoice_number]);
        $lines[] = '(isi 4 digit terakhir nomor WA ini untuk melihat detail)';
        $lines[] = '';
        $lines[] = 'Terima kasih.';

        return implode("\n", $lines);
    }

    /** Nomor WA format internasional (62...) untuk link wa.me. */
    public function getWhatsappNumberAttribute(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->contact_phone);

        return $digits === '' ? null : preg_replace('/^0/', '62', $digits);
    }

    /**
     * Cek 4 digit terakhir nomor WA (verifikasi pesanan tamu di halaman Cek Pesanan).
     */
    public function phoneEndsWith(string $last4): bool
    {
        $digits = preg_replace('/\D/', '', (string) $this->contact_phone);

        return strlen($last4) === 4 && $digits !== '' && str_ends_with($digits, $last4);
    }

    /** Link Google Maps ke titik antar (tanpa API key). */
    public function getMapsUrlAttribute(): ?string
    {
        if ($this->delivery_lat === null || $this->delivery_lng === null) {
            return null;
        }

        return "https://www.google.com/maps/dir/?api=1&destination={$this->delivery_lat},{$this->delivery_lng}";
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function getDeliveryLabelAttribute(): string
    {
        return $this->delivery_method === 'delivery' ? 'Antar Kurir' : 'Ambil di Toko';
    }

    /** Total barang ATK (tanpa ongkir). */
    public function getProductTotalAttribute(): float
    {
        return (float) $this->items->whereNotNull('product_id')->sum('subtotal');
    }

    /** Total jasa cetak (tanpa ongkir). */
    public function getServiceTotalAttribute(): float
    {
        return (float) $this->items->whereNotNull('print_service_id')->sum('subtotal');
    }
}
