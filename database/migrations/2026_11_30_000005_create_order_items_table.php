<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Detail item transaksi. Satu baris berisi SALAH SATU:
     * - product_id        → pembelian barang ATK
     * - print_service_id  → jasa cetak (boleh disertai document_file)
     *
     * Produk/layanan yang sudah pernah dipesan tidak bisa dihapus (RESTRICT)
     * agar riwayat transaksi & laporan tetap utuh.
     */
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('print_service_id')->nullable()->constrained('print_services')->restrictOnDelete()->cascadeOnUpdate();
            $table->integer('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->string('document_file')->nullable(); // path relatif di disk "public", mis. documents/xxx.pdf
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
