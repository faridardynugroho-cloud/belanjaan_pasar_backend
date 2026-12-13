<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('vouchers', 'points_cost')) {
            return;
        }

        Schema::table('vouchers', function (Blueprint $table) {
            // null = voucher tidak bisa ditukar dengan poin (hanya lewat kode)
            $table->unsignedInteger('points_cost')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('vouchers', 'points_cost')) {
            Schema::table('vouchers', function (Blueprint $table) {
                $table->dropColumn('points_cost');
            });
        }
    }
};