<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lokasi antar dari peta + patokan + jarak (untuk ongkir) + info kurir.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('delivery_lat', 10, 7)->nullable()->after('delivery_address');
            $table->decimal('delivery_lng', 10, 7)->nullable()->after('delivery_lat');
            $table->string('delivery_landmark')->nullable()->after('delivery_lng');
            $table->decimal('delivery_distance_km', 6, 2)->nullable()->after('delivery_landmark');
            $table->string('courier_info')->nullable()->after('delivery_distance_km');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['delivery_lat', 'delivery_lng', 'delivery_landmark', 'delivery_distance_km', 'courier_info']);
        });
    }
};
