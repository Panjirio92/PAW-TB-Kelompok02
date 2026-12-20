<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Setiap uang masuk/keluar untuk satu pesanan dicatat terpisah:
     *   - bayar di muka (QRIS/transfer + bukti, diverifikasi staf)
     *   - bayar saat ambil/terima (tunai/QRIS di toko, dicatat staf)
     *   - pengembalian dana (amount negatif) saat pesanan berbayar dibatalkan
     * Ringkasannya disalin ke orders.paid_amount & orders.payment_status agar mudah difilter.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->enum('method', ['tunai', 'qris', 'transfer']);
            $table->decimal('amount', 12, 2);
            $table->enum('status', ['menunggu', 'diterima', 'ditolak'])->default('menunggu');
            $table->string('proof_file')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('requires_prepayment')->default(false)->after('total_amount');
            $table->decimal('paid_amount', 12, 2)->default(0)->after('requires_prepayment');
            $table->enum('payment_status', ['belum_bayar', 'menunggu_verifikasi', 'kurang_bayar', 'lunas'])
                ->default('belum_bayar')->after('paid_amount');
            $table->timestamp('estimated_ready_at')->nullable()->after('completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['requires_prepayment', 'paid_amount', 'payment_status', 'estimated_ready_at']);
        });
        Schema::dropIfExists('payments');
    }
};
