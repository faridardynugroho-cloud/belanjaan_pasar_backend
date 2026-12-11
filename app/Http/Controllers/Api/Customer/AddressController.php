<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\SaveAddressRequest;
use App\Http\Resources\Marketplace\AddressResource;
use App\Models\Address;
use App\Models\Market;
use App\Models\User;
use App\Services\CatalogMarketResolver;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class AddressController extends Controller
{
    public function __construct(private readonly CatalogMarketResolver $markets) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return AddressResource::collection(
            $request->user()->addresses()->with('market')->orderBy('address_id')->get(),
        );
    }

    /**
     * Alamat pertama otomatis jadi alamat utama. Pasar dan jarak ditentukan backend dari koordinat:
     * 404 OUT_OF_COVERAGE di luar jangkauan, 422 MARKET_CHOICE_REQUIRED / MARKET_NOT_AVAILABLE
     * bila pilihan pasar kurang atau salah (aturan sama dengan katalog).
     */
    public function store(SaveAddressRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        $pasar = $this->markets->resolve(
            (float) $data['latitude'],
            (float) $data['longitude'],
            isset($data['market_id']) ? (int) $data['market_id'] : null,
        );

        $address = DB::transaction(function () use ($user, $data, $pasar) {
            $jadiUtama = ! $user->addresses()->where('is_default', true)->exists()
                || (bool) ($data['is_default'] ?? false);

            if ($jadiUtama) {
                $user->addresses()->update(['is_default' => false]);
            }

            return $user->addresses()->create(
                $this->atribut($data, $user, $pasar) + ['is_default' => $jadiUtama],
            );
        });

        return (new AddressResource($address))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $address): AddressResource
    {
        return new AddressResource($this->milik($request, $address));
    }

    /** Pasar dihitung ulang hanya bila titik berubah, pasar diganti, atau alamat lama belum punya pasar. */
    public function update(SaveAddressRequest $request, int $address): AddressResource
    {
        /** @var User $user */
        $user = $request->user();
        $model = $this->milik($request, $address);
        $data = $request->validated();

        $lat = (float) $data['latitude'];
        $lng = (float) $data['longitude'];
        $marketId = isset($data['market_id']) ? (int) $data['market_id'] : null;

        $titikBerubah = round($lat, 6) !== round((float) $model->latitude, 6)
            || round($lng, 6) !== round((float) $model->longitude, 6);
        $perluPasar = $titikBerubah
            || $model->market_id === null
            || ($marketId !== null && $marketId !== (int) $model->market_id);

        $pasar = $perluPasar ? $this->markets->resolve($lat, $lng, $marketId) : null;

        DB::transaction(function () use ($user, $model, $data, $pasar) {
            $model->fill($this->atribut($data, $user, $pasar));

            if ($data['is_default'] ?? false) {
                $user->addresses()->whereKeyNot($model->getKey())->update(['is_default' => false]);
                $model->is_default = true;
            }

            $model->save();
        });

        return new AddressResource($model->refresh());
    }

    /** Alamat utama yang dihapus digantikan alamat tertua yang tersisa. */
    public function destroy(Request $request, int $address): JsonResponse
    {
        $model = $this->milik($request, $address);

        DB::transaction(function () use ($request, $model) {
            $adalahUtama = (bool) $model->is_default;
            $model->delete();

            if ($adalahUtama) {
                $request->user()->addresses()->orderBy('address_id')->first()?->update(['is_default' => true]);
            }
        });

        return response()->json(['message' => 'Alamat dihapus.']);
    }

    public function setDefault(Request $request, int $address): AddressResource
    {
        $model = $this->milik($request, $address);

        DB::transaction(function () use ($request, $model) {
            $request->user()->addresses()->whereKeyNot($model->getKey())->update(['is_default' => false]);
            $model->update(['is_default' => true]);
        });

        return new AddressResource($model->refresh());
    }

    /** Hanya alamat milik customer yang sedang login; milik orang lain sama saja dengan tidak ada. */
    private function milik(Request $request, int $id): Address
    {
        $address = $request->user()->addresses()->whereKey($id)->first();

        if (! $address) {
            throw new HttpResponseException(response()->json([
                'error_code' => 'ADDRESS_NOT_FOUND',
                'message' => 'Alamat tidak ditemukan.',
            ], 404));
        }

        return $address;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{market: Market, distance_km: float}|null  $pasar
     * @return array<string, mixed>
     */
    private function atribut(array $data, User $user, ?array $pasar): array
    {
        $atribut = [
            'label' => $data['label'],
            'recipient_name' => $data['recipient_name'],
            'recipient_phone' => $data['recipient_phone'],
            'street_address' => $data['street_address'],
            'kelurahan' => $data['kelurahan'],
            'kecamatan' => $data['kecamatan'],
            'city' => $data['city'],
            'postal_code' => $data['postal_code'] ?? null,
            'landmark' => $data['landmark'] ?? null,
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
        ];

        if ($pasar !== null) {
            $atribut['market_id'] = $pasar['market']->market_id;
            $atribut['distance_km'] = $pasar['distance_km'];
        }

        return $atribut;
    }
}
