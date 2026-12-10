<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pasar yang melayani alamat ini dan jarak tempuhnya. Diisi backend saat alamat disimpan
     * (lewat MarketLocator), jadi aplikasi tidak perlu menghitung sendiri.
     */
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->foreignId('market_id')->nullable()->after('longitude')
                ->constrained('markets', 'market_id')->nullOnDelete();
            $table->decimal('distance_km', 6, 2)->nullable()->after('market_id');
        });
    }

    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('market_id');
            $table->dropColumn('distance_km');
        });
    }
};
