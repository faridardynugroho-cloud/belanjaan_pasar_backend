<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cek dulu apa yang sudah ada (migration ini pernah jalan sebagian)
        $adaFulfillment = Schema::hasColumn('orders', 'fulfillment_type');
        $adaEstimasi = Schema::hasColumn('orders', 'estimated_at');
        $adaSelesai = Schema::hasColumn('orders', 'completed_at');

        Schema::table('orders', function (Blueprint $table) use ($adaFulfillment, $adaEstimasi, $adaSelesai) {
            if (! $adaFulfillment) {
                $table->enum('fulfillment_type', ['delivery', 'pickup'])
                    ->default('delivery')->after('shopping_request_id');
            }
            if (! $adaEstimasi) {
                $table->dateTime('estimated_at')->nullable();
            }
            if (! $adaSelesai) {
                $table->dateTime('completed_at')->nullable();
            }
        });

        // Ambil di toko: tidak ada alamat pengiriman. Aman dijalankan berulang.
        Schema::table('orders', function (Blueprint $table) {
            $table->text('shipping_address')->nullable()->change();
            $table->decimal('shipping_latitude', 10, 7)->nullable()->change();
            $table->decimal('shipping_longitude', 10, 7)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['fulfillment_type', 'estimated_at', 'completed_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->text('shipping_address')->nullable(false)->change();
            $table->decimal('shipping_latitude', 10, 7)->nullable(false)->change();
            $table->decimal('shipping_longitude', 10, 7)->nullable(false)->change();
        });
    }
};