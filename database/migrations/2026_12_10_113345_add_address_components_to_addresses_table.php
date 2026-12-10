<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->text('street_address')->nullable()->after('recipient_phone'); // alamat lengkap + RT/RW + nomor
            $table->string('kelurahan', 100)->nullable()->after('street_address');
            $table->string('kecamatan', 100)->nullable()->after('kelurahan');
            $table->string('city', 100)->nullable()->after('kecamatan');           // kota / kabupaten
            $table->string('postal_code', 10)->nullable()->after('city');
            $table->string('landmark')->nullable()->after('postal_code');          // patokan rumah
        });
    }

    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropColumn(['street_address', 'kelurahan', 'kecamatan', 'city', 'postal_code', 'landmark']);
        });
    }
};