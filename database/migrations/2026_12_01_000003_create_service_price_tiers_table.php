<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Harga grosir bertingkat per layanan.
     * Contoh Fotokopi: ≥100 lembar Rp250, ≥500 lembar Rp200.
     */
    public function up(): void
    {
        Schema::create('service_price_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('print_service_id')->constrained('print_services')->cascadeOnDelete();
            $table->unsignedInteger('min_qty');
            $table->decimal('price_per_unit', 12, 2);
            $table->decimal('duplex_price_per_unit', 12, 2)->nullable();
            $table->timestamps();

            $table->unique(['print_service_id', 'min_qty']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_price_tiers');
    }
};
