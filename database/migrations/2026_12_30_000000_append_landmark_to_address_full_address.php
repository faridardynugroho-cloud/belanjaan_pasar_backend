<?php

use App\Models\Address;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Alamat yang sudah punya patokan: susun ulang full_address agar patokannya ikut. */
    public function up(): void
    {
        DB::table('addresses')
            ->whereNotNull('landmark')
            ->whereNotNull('street_address')
            ->orderBy('address_id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('addresses')->where('address_id', $row->address_id)->update([
                        'full_address' => Address::buildFullAddress(
                            $row->street_address,
                            $row->kelurahan,
                            $row->kecamatan,
                            $row->city,
                            $row->postal_code,
                            $row->landmark,
                        ),
                    ]);
                }
            }, 'address_id');
    }

    public function down(): void
    {
        // Tidak perlu dikembalikan: full_address selalu bisa disusun ulang dari kolomnya.
    }
};
