<?php

namespace App\Http\Resources\Marketplace;

use App\Models\Address;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Address */
class AddressResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'address_id' => $this->address_id,
            'label' => $this->label,
            'recipient_name' => $this->recipient_name,
            'recipient_phone' => $this->recipient_phone,
            'street_address' => $this->street_address,
            'kelurahan' => $this->kelurahan,
            'kecamatan' => $this->kecamatan,
            'city' => $this->city,
            'postal_code' => $this->postal_code,
            'landmark' => $this->landmark,
            'full_address' => $this->full_address,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'market_id' => $this->market_id,
            'market_name' => $this->market?->name,
            'distance_km' => $this->distance_km !== null ? (float) $this->distance_km : null,
            'is_default' => (bool) $this->is_default,
        ];
    }
}
