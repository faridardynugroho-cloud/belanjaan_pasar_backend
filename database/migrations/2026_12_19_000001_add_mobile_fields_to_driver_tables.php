<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->string('avatar_url')->nullable()->after('role');
            $table->string('account_pin')->nullable()->after('avatar_url');
            $table->string('transfer_pin')->nullable()->after('account_pin');
        });

        Schema::table('driver_profiles', function (Blueprint $table) {
            $table->string('bank_account', 30)->nullable()->after('domicile_address');
            $table->string('bank_name', 30)->nullable()->after('bank_account');
            $table->string('operational_region')->nullable()->after('bank_name');
            $table->boolean('agreed_to_terms')->default(false)->after('operational_region');
            $table->dateTime('sop_acknowledged_at')->nullable()->after('agreed_to_terms');
            $table->boolean('auto_accept')->default(false)->after('sop_acknowledged_at');
            $table->date('tax_expired_at')->nullable()->after('auto_accept');
        });

        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->string('pickup_proof_photo')->nullable()->after('completed_at');
            $table->dateTime('picked_up_at')->nullable()->after('pickup_proof_photo');
            $table->boolean('sop_confirmed')->default(false)->after('received_note');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->dropColumn(['pickup_proof_photo', 'picked_up_at', 'sop_confirmed']);
        });

        Schema::table('driver_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'bank_account',
                'bank_name',
                'operational_region',
                'agreed_to_terms',
                'sop_acknowledged_at',
                'auto_accept',
                'tax_expired_at',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['avatar_url', 'account_pin', 'transfer_pin']);
        });
    }
};
