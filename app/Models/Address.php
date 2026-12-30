<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Address extends Model
{
    protected $primaryKey = 'address_id';

    /** Kolom pembentuk full_address. Patokan (landmark) ditulis paling akhir dalam kurung. */
    public const ADDRESS_PARTS = ['street_address', 'kelurahan', 'kecamatan', 'city', 'postal_code', 'landmark'];

    protected $fillable = [
        'user_id',
        'label',
        'recipient_name',
        'recipient_phone',
        'street_address',
        'kelurahan',
        'kecamatan',
        'city',
        'postal_code',
        'landmark',
        'full_address',
        'latitude',
        'longitude',
        'market_id',
        'distance_km',
        'is_default',
    ];

    protected static function booted(): void
    {
        // full_address selalu disusun ulang dari kolom-kolomnya saat alamat dibuat atau salah satunya berubah.
        // Catatan: update massal lewat query builder (Address::where(...)->update()) melewati hook ini.
        static::saving(function (Address $address) {
            if ($address->exists && ! $address->isDirty(self::ADDRESS_PARTS)) {
                return;
            }

            $full = self::buildFullAddress(
                $address->street_address,
                $address->kelurahan,
                $address->kecamatan,
                $address->city,
                $address->postal_code,
                $address->landmark,
            );

            // Alamat lama (hanya full_address, kolom pecahan kosong) dibiarkan apa adanya.
            if ($full !== '') {
                $address->full_address = $full;
            }
        });
    }

    /** "Jl. Melati No. 14 RT 04/RW 02, Petukangan Utara, Pesanggrahan, Jakarta Selatan 12260 (Pagar hijau)" */
    public static function buildFullAddress(
        ?string $street,
        ?string $kelurahan,
        ?string $kecamatan,
        ?string $city,
        ?string $postalCode,
        ?string $landmark = null,
    ): string {
        $kotaKodePos = trim(trim((string) $city) . ' ' . trim((string) $postalCode));

        $alamat = implode(', ', array_filter([
            trim((string) $street),
            trim((string) $kelurahan),
            trim((string) $kecamatan),
            $kotaKodePos,
        ], fn(string $bagian) => $bagian !== ''));

        // Enter di kolom patokan diratakan jadi satu spasi.
        $patokan = trim((string) preg_replace('/\s+/u', ' ', (string) $landmark));

        // Patokan saja tidak membentuk alamat (alamat lama tanpa kolom pecahan tidak boleh tertimpa).
        if ($alamat === '' || $patokan === '') {
            return $alamat;
        }

        return "{$alamat} ({$patokan})";
    }

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'distance_km' => 'decimal:2',
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    /** Market aktif terdekat dari koordinat alamat ini. */
    public function nearestMarket(): ?Market
    {
        return Market::active()
            ->nearestTo((float) $this->latitude, (float) $this->longitude)
            ->first();
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class, 'market_id', 'market_id');
    }
}
