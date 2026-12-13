<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id('point_transaction_id');
            $table->foreignId('user_id')
                ->constrained('users', 'user_id')->cascadeOnDelete();
            $table->enum('type', [
                'daily_checkin',
                'review_reward',
                'voucher_redeem',
                'refund',
                'adjustment',
            ]);
            $table->foreignId('product_review_id')->nullable()->unique()
                ->constrained('product_reviews', 'product_review_id')->nullOnDelete();
            $table->integer('amount');                          // + menambah, - mengurangi
            $table->unsignedInteger('balance_after');           // saldo setelah transaksi
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('point_transactions');
    }
};
