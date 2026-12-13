<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $adaFulfillment = Schema::hasColumn('shopping_requests', 'fulfillment_type');
        $adaEstimasi = Schema::hasColumn('shopping_requests', 'estimated_at');
        $adaSelesai = Schema::hasColumn('shopping_requests', 'completed_at');

        Schema::table('shopping_requests', function (Blueprint $table) use ($adaFulfillment, $adaEstimasi, $adaSelesai) {
            if (! $adaFulfillment) {
                $table->enum('fulfillment_type', ['delivery', 'pickup'])
                    ->default('delivery')->after('market_id');
            }
            if (! $adaEstimasi) {
                $table->dateTime('estimated_at')->nullable();
            }
            if (! $adaSelesai) {
                $table->dateTime('completed_at')->nullable();
            }
        });

        Schema::table('shopping_requests', function (Blueprint $table) {
            $table->text('shipping_address')->nullable()->change();
            $table->decimal('shipping_latitude', 10, 7)->nullable()->change();
            $table->decimal('shipping_longitude', 10, 7)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('shopping_requests', function (Blueprint $table) {
            $table->dropColumn(['fulfillment_type', 'estimated_at', 'completed_at']);
        });

        Schema::table('shopping_requests', function (Blueprint $table) {
            $table->text('shipping_address')->nullable(false)->change();
            $table->decimal('shipping_latitude', 10, 7)->nullable(false)->change();
            $table->decimal('shipping_longitude', 10, 7)->nullable(false)->change();
        });
    }
};