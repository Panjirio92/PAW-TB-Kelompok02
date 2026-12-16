<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - Status baru "dibatalkan" (oleh staf/pemilik, wajib alasan)
     * - completed_at: kapan pesanan selesai & dibayar → dasar laporan harian (setoran kas)
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->enum('status', ['menunggu', 'diproses', 'siap_diambil', 'sedang_diantar', 'selesai', 'dibatalkan'])
                ->default('menunggu')->change();
            $table->string('cancel_reason')->nullable()->after('status');
            $table->timestamp('cancelled_at')->nullable()->after('cancel_reason');
            $table->timestamp('completed_at')->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['cancel_reason', 'cancelled_at', 'completed_at']);
            $table->enum('status', ['menunggu', 'diproses', 'siap_diambil', 'sedang_diantar', 'selesai'])
                ->default('menunggu')->change();
        });
    }
};
