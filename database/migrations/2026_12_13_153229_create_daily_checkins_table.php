<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_checkins', function (Blueprint $table) {
            $table->id('daily_checkin_id');
            $table->foreignId('user_id')
                ->constrained('users', 'user_id')->cascadeOnDelete();
            $table->date('claim_date');                         // tanggal klaim (WIB)
            $table->unsignedTinyInteger('cycle_day');           // hari ke-1 sampai 7
            $table->unsignedInteger('points');                  // poin yang didapat
            $table->timestamps();

            // satu klaim per user per hari, dijaga langsung oleh database
            $table->unique(['user_id', 'claim_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_checkins');
    }
};