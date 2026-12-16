<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Detail cetak per item jasa:
     *   page_count  → jumlah halaman file / dokumen asli
     *   page_range  → "1-5, 8" (NULL = semua halaman)
     *   copies      → rangkap
     *   duplex      → bolak-balik
     *   quantity    → (kolom lama) jumlah LEMBAR yang ditagih / jumlah unit
     *   result_file → hasil scan yang diunggah staf
     */
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('page_count')->nullable()->after('quantity');
            $table->string('page_range', 100)->nullable()->after('page_count');
            $table->unsignedInteger('copies')->default(1)->after('page_range');
            $table->boolean('duplex')->default(false)->after('copies');
            $table->string('result_file')->nullable()->after('document_file');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['page_count', 'page_range', 'copies', 'duplex', 'result_file']);
        });
    }
};
