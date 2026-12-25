<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Index baru dibuat dulu: MySQL butuh index untuk foreign key user_id
        Schema::table('carts', function (Blueprint $table) {
            $table->unique(['user_id', 'market_id']);
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
        });
    }

    public function down(): void
    {
        // Gagal kalau sudah ada customer dengan lebih dari satu keranjang
        Schema::table('carts', function (Blueprint $table) {
            $table->unique('user_id');
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'market_id']);
        });
    }
};