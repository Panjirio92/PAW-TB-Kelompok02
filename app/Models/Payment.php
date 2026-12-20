<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const METHODS = ['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer bank'];

    protected $fillable = ['order_id', 'method', 'amount', 'status', 'proof_file', 'note', 'verified_by', 'verified_at', 'void_reason', 'voided_by', 'voided_at', 'reference', 'reference_key'];

    protected function casts(): array
    {
        return [
            'amount'      => 'decimal:2',
            'verified_at' => 'datetime',
            'voided_at'   => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Bentuk rapi nomor referensi untuk dibandingkan: huruf besar, hanya huruf/angka, tanpa nol di depan.
     * "000 4652-75536" dan "465275536" dianggap nomor yang sama.
     */
    public static function referenceKey(?string $reference): ?string
    {
        $key = ltrim(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $reference)), '0');

        return $key === '' ? null : $key;
    }

    /** Pembayaran lain (masih dicek atau sudah diterima) yang memakai nomor referensi yang sama. */
    public static function findDuplicateReference(?string $reference, ?int $exceptId = null): ?self
    {
        $key = self::referenceKey($reference);
        if (! $key) {
            return null;
        }

        return self::with('order')
            ->where('reference_key', $key)
            ->whereIn('status', ['menunggu', 'diterima'])
            ->where('amount', '>', 0)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->first();
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * Alasan pembayaran ini TIDAK boleh dibatalkan oleh $user, atau null jika boleh.
     * - Hanya uang masuk yang sudah diterima (bukan pengembalian dana).
     * - Pesanan masih berjalan (pesanan selesai/dibatalkan sudah dihitung di laporan).
     * - Staf: hanya pembayaran yang ia terima sendiri, di hari yang sama (sebelum setoran kas).
     *   Pemilik: pembayaran siapa pun, kapan pun selama pesanan masih berjalan.
     */
    public function voidBlockedReason(User $user): ?string
    {
        return match (true) {
            $this->status !== 'diterima' || $this->isRefund() => 'Hanya pembayaran yang sudah diterima yang bisa dibatalkan.',
            ! $this->order->isOpen()                          => 'Pesanan sudah ' . ($this->order->status === 'selesai' ? 'selesai' : 'dibatalkan') . ', pembayaran tidak bisa diubah lagi.',
            $user->role === 'pemilik'                         => null,
            $this->verified_by !== $user->id                  => 'Hanya staf yang menerima pembayaran ini atau pemilik yang bisa membatalkannya.',
            ! $this->verified_at?->isToday()                  => 'Pembayaran dari hari sebelumnya sudah masuk setoran. Minta pemilik untuk membatalkannya.',
            default                                           => null,
        };
    }

    public function getMethodLabelAttribute(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }

    public function isRefund(): bool
    {
        return (float) $this->amount < 0;
    }
}
