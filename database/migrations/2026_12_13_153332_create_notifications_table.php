<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id('notification_id');
            $table->foreignId('user_id')
                ->constrained('users', 'user_id')->cascadeOnDelete();
            $table->enum('category', ['order', 'promo', 'store']);   // pesanan, promo, info toko
            $table->string('title');
            $table->text('body');
            $table->foreignId('order_id')->nullable()
                ->constrained('orders', 'order_id')->nullOnDelete();
            $table->foreignId('shopping_request_id')->nullable()
                ->constrained('shopping_requests', 'shopping_request_id')->nullOnDelete();
            $table->foreignId('market_product_id')->nullable()
                ->constrained('market_products', 'market_product_id')->nullOnDelete();
            $table->dateTime('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'category', 'created_at']);
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};