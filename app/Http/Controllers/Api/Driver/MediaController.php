<?php

namespace App\Http\Controllers\Api\Driver;

use App\Http\Controllers\Controller;
use App\Support\ApiV1;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class MediaController extends Controller
{
    private const ALLOWED_CATEGORIES = [
        'ktp',
        'selfie',
        'sim',
        'stnk',
        'vehicle',
        'avatar',
        'pickup_proof',
        'handover_proof',
    ];

    public function upload(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'category' => ['required', 'string', 'in:' . implode(',', self::ALLOWED_CATEGORIES)],
        ]);

        if ($validator->fails()) {
            return ApiV1::error(
                'VALIDATION_ERROR',
                $validator->errors()->first(),
                422,
                $validator->errors()->toArray(),
            );
        }

        $category = $request->string('category')->toString();
        $file = $request->file('file');
        $directory = in_array($category, ['pickup_proof', 'handover_proof'], true)
            ? "delivery-proofs/{$category}"
            : "driver-docs/{$category}";

        $ext = $file->getClientOriginalExtension() ?: 'jpg';
        $filename = now()->timestamp . '-' . Str::random(10) . '.' . $ext;
        $fileKey = $file->storeAs($directory, $filename, 'public');

        return ApiV1::ok([
            'fileKey' => $fileKey,
            'url' => url(Storage::disk('public')->url($fileKey)),
        ]);
    }
}
