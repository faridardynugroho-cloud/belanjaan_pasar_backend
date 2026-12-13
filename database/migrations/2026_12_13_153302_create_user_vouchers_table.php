<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_vouchers', function (Blueprint $table) {
            $table->id('user_voucher_id');
            $table->foreignId('user_id')
                ->constrained('users', 'user_id')->cascadeOnDelete();
            $table->foreignId('voucher_id')
                ->constrained('vouchers', 'voucher_id')->restrictOnDelete();
            $table->unsignedInteger('points_spent');            // harga poin saat ditukar
            $table->dateTime('redeemed_at');
            $table->dateTime('used_at')->nullable();            // terisi saat dipakai di pesanan
            $table->timestamps();

            // status aktif / terpakai / kedaluwarsa diturunkan dari used_at dan vouchers.ends_at
            $table->index(['user_id', 'used_at']);
            $table->index('voucher_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_vouchers');
    }
};