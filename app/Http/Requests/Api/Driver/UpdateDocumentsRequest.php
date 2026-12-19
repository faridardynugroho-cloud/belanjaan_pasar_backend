<?php

namespace App\Http\Requests\Api\Driver;

use App\Models\DriverDocumentCheck;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('vehicle_plate') && is_string($this->input('vehicle_plate'))) {
            $this->merge([
                'vehicle_plate' => strtoupper($this->input('vehicle_plate')),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $profile = $this->user()?->driverProfile()->with(['document', 'vehicle'])->first();
        $documentId = $profile?->document?->driver_document_id;
        $vehicleId = $profile?->vehicle?->driver_vehicle_id;
        $maxYear = (int) now()->addYear()->format('Y');

        return [
            'domicile_address' => ['sometimes', 'required', 'string', 'max:1000'],

            // Identitas & SIM
            'nik' => [
                'sometimes',
                'required',
                'digits:16',
                Rule::unique('driver_documents', 'nik')->ignore($documentId, 'driver_document_id'),
            ],
            'ktp_photo' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'selfie_photo' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'sim_type' => ['sometimes', 'required', Rule::in(['C', 'c'])],
            'sim_number' => ['sometimes', 'required', 'string', 'max:20'],
            'sim_photo' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'sim_expired_at' => ['sometimes', 'required', 'date', 'after:today'],

            // Kendaraan
            'vehicle_type' => ['sometimes', 'required', 'string', 'max:50'],
            'vehicle_brand' => ['sometimes', 'required', 'string', 'max:50'],
            'vehicle_model' => ['sometimes', 'required', 'string', 'max:50'],
            'vehicle_plate' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('driver_vehicles', 'vehicle_plate')->ignore($vehicleId, 'driver_vehicle_id'),
            ],
            'vehicle_color' => ['sometimes', 'required', 'string', 'max:30'],
            'production_year' => ['sometimes', 'required', 'integer', 'min:1990', 'max:'.$maxYear],
            'vehicle_photo' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'stnk_photo' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $updatableFields = [
                'domicile_address',
                'nik',
                'ktp_photo',
                'selfie_photo',
                'sim_number',
                'sim_photo',
                'sim_expired_at',
                'vehicle_type',
                'vehicle_brand',
                'vehicle_model',
                'vehicle_plate',
                'vehicle_color',
                'production_year',
                'vehicle_photo',
                'stnk_photo',
            ];

            $hasAnyInput = collect($updatableFields)->contains(
                fn (string $field) => $this->hasFile($field) || $this->filled($field)
            );

            if (! $hasAnyInput) {
                $validator->errors()->add('documents', 'Minimal satu dokumen atau data yang diperbaiki harus dikirim.');

                return;
            }

            $profile = $this->user()?->driverProfile()->with(['document', 'vehicle'])->first();
            if (! $profile) {
                return;
            }

            $invalidItems = $profile->documentChecks()
                ->where('status', DriverDocumentCheck::STATUS_INVALID)
                ->pluck('item');

            $itemRequirements = [
                DriverDocumentCheck::ITEM_KTP => ['ktp_photo', ['ktp_photo', 'nik']],
                DriverDocumentCheck::ITEM_SELFIE => ['selfie_photo', ['selfie_photo']],
                DriverDocumentCheck::ITEM_SIM => ['sim_photo', ['sim_photo', 'sim_number', 'sim_expired_at']],
                DriverDocumentCheck::ITEM_VEHICLE => ['vehicle_photo', ['vehicle_photo', 'vehicle_type', 'vehicle_brand', 'vehicle_model', 'vehicle_color', 'production_year']],
                DriverDocumentCheck::ITEM_STNK => ['stnk_photo', ['stnk_photo', 'vehicle_plate']],
            ];

            foreach ($invalidItems as $item) {
                if (! isset($itemRequirements[$item])) {
                    continue;
                }

                [$errorKey, $acceptedFields] = $itemRequirements[$item];
                $provided = collect($acceptedFields)->contains(
                    fn (string $field) => $this->hasFile($field) || $this->filled($field)
                );

                if (! $provided) {
                    $label = DriverDocumentCheck::labelItem($item);
                    $validator->errors()->add($errorKey, "Dokumen {$label} ditandai tidak valid dan wajib diperbarui.");
                }
            }
        });
    }
}
