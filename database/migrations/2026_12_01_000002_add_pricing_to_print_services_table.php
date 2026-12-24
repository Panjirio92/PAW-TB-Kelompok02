<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * service_type menentukan cara hitung di kalkulator:
     *   print     → unggah file, jumlah halaman dibaca otomatis, harga per lembar
     *   fotokopi  → dokumen dibawa ke toko, isi jumlah halaman asli, harga per lembar
     *   scan      → staf mengunggah hasil scan untuk diunduh pelanggan, harga per lembar
     *   finishing → jilid, laminating, dll. Harga per unit
     *
     * duplex_price_per_unit: harga per LEMBAR bolak-balik. NULL = tidak melayani bolak-balik.
     */
    public function up(): void
    {
        Schema::table('print_services', function (Blueprint $table) {
            $table->enum('service_type', ['print', 'fotokopi', 'scan', 'finishing'])->default('print')->after('service_name');
            $table->decimal('duplex_price_per_unit', 12, 2)->nullable()->after('price_per_unit');
        });
    }

    public function down(): void
    {
        Schema::table('print_services', function (Blueprint $table) {
            $table->dropColumn(['service_type', 'duplex_price_per_unit']);
        });
    }
};
