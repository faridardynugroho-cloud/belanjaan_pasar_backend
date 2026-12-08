<?php

namespace App\Http\Requests\Api\Catalog;

use Illuminate\Foundation\Http\FormRequest;

class CategoryIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
       public function rules(): array
    {
        return [
            'latitude' => ['nullable', 'required_with:longitude,market_id', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude,market_id', 'numeric', 'between:-180,180'],
            'market_id' => ['nullable', 'integer'],
        ];
    }
}