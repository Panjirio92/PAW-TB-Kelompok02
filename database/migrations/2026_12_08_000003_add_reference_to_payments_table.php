<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nomor referensi transaksi (RRN / Ref ID / No. Referensi) dari bukti QRIS atau transfer.
 * - reference      : apa adanya seperti ditulis, untuk dicari staf di aplikasi merchant.
 * - reference_key  : versi rapi (huruf besar, tanpa spasi/strip, tanpa nol di depan) untuk cek nomor dobel.
 *   Nol di depan dibuang karena BCA kadang menulis RRN dengan tambahan 000.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('reference', 64)->nullable()->after('proof_file');
            $table->string('reference_key', 64)->nullable()->index()->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['reference_key']);
            $table->dropColumn(['reference', 'reference_key']);
        });
    }
};
