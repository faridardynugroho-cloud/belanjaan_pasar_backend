<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voucher_usages', function (Blueprint $table) {
            $table->foreignId('user_voucher_id')->nullable()->after('order_id')
                ->constrained('user_vouchers', 'user_voucher_id')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('voucher_usages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_voucher_id');
        });
    }
};