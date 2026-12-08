<?php

namespace App\Http\Requests\Api\Customer;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => mb_strtolower(trim($this->email))]);
        }
    }

    /**
     * Email/telepon dianggap terpakai kalau milik akun terverifikasi atau bukan customer.
     * Pendaftaran customer yang belum verifikasi OTP boleh diulang.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $terpakai = fn ($query) => $query
            ->whereNotNull('email_verified_at')
            ->orWhere('role', '!=', 'customer');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->where($terpakai)],
            'phone' => ['required', 'string', 'max:20', Rule::unique('users', 'phone')->where($terpakai)],
            'password' => ['required', 'string', 'min:8'],
        ];
    }
}