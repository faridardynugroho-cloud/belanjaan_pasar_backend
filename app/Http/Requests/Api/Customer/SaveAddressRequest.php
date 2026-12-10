<?php

namespace App\Http\Requests\Api\Customer;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Dipakai untuk tambah (POST) dan ubah (PUT) alamat: ubah selalu mengirim data lengkap. */
class SaveAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * full_address tidak diterima dari aplikasi: backend menyusunnya dari kolom-kolom di bawah.
     * Jangkauan dan pasar ditentukan backend dari koordinat; market_id hanya pilihan customer
     * bila ada lebih dari satu pasar yang melayani titik itu.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:50'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_phone' => ['nullable', 'string', 'max:20'], // kosong: pakai nomor akun customer
            'street_address' => ['required', 'string', 'max:500'],
            'kelurahan' => ['required', 'string', 'max:100'],
            'kecamatan' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'market_id' => ['nullable', 'integer', 'exists:markets,market_id'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
