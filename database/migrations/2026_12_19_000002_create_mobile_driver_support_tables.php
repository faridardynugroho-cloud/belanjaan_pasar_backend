<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            $table->string('code', 10);
            $table->dateTime('expires_at');
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'user_id')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('driver_wallets', function (Blueprint $table) {
            $table->id('driver_wallet_id');
            $table->foreignId('driver_profile_id')->unique()
                ->constrained('driver_profiles', 'driver_profile_id')->cascadeOnDelete();
            $table->bigInteger('balance')->default(0);
            $table->string('main_account')->nullable();
            $table->string('owner_name')->nullable();
            $table->timestamps();
        });

        Schema::create('driver_wallet_transactions', function (Blueprint $table) {
            $table->id('driver_wallet_transaction_id');
            $table->foreignId('driver_wallet_id')
                ->constrained('driver_wallets', 'driver_wallet_id')->cascadeOnDelete();
            $table->string('tx_id', 64)->unique();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->string('title');
            $table->bigInteger('amount');
            $table->enum('kind', ['payment', 'refund', 'withdraw', 'topup', 'transfer']);
            $table->enum('status', ['pending', 'paid', 'success', 'failed'])->default('pending');
            $table->string('method', 30)->nullable();
            $table->string('va_number', 64)->nullable();
            $table->text('qris_string')->nullable();
            $table->string('bank_id', 30)->nullable();
            $table->string('account_number', 30)->nullable();
            $table->string('owner_name')->nullable();
            $table->string('note')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            $table->index(['driver_wallet_id', 'created_at']);
        });

        Schema::create('driver_document_update_requests', function (Blueprint $table) {
            $table->id('driver_document_update_request_id');
            $table->foreignId('driver_profile_id')
                ->constrained('driver_profiles', 'driver_profile_id')->cascadeOnDelete();
            $table->string('ticket', 64)->unique();
            $table->enum('type', ['sim_update', 'vehicle_year_update']);
            $table->json('payload');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('admin_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()
                ->constrained('users', 'user_id')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['driver_profile_id', 'type', 'status'], 'driver_doc_upd_req_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_document_update_requests');
        Schema::dropIfExists('driver_wallet_transactions');
        Schema::dropIfExists('driver_wallets');
        Schema::dropIfExists('refresh_tokens');
        Schema::dropIfExists('otp_codes');
    }
};
