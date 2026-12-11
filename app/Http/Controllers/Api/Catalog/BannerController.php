<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\MarketProduct;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BannerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'market_id' => ['nullable', 'integer'],
        ]);
        $marketId = isset($data['market_id']) ? (int) $data['market_id'] : null;

        $banners = Banner::query()
            ->tayang()
            ->orderBy('sort_order')
            ->orderBy('banner_id')
            ->get();

        // Banner produk menyimpan product_id; app butuh market_product_id milik pasar customer.
        $productIds = $banners
            ->where('target_type', Banner::TARGET_PRODUCT)
            ->pluck('target_value')
            ->filter()
            ->all();

        $marketProducts = ($marketId && $productIds)
            ? MarketProduct::query()
                ->where('market_id', $marketId)
                ->whereIn('product_id', $productIds)
                ->available()
                ->pluck('market_product_id', 'product_id')
            : collect();

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');

        $result = $banners->map(function (Banner $banner) use ($disk, $marketProducts) {
            $type = $banner->target_type ?: Banner::TARGET_NONE;
            $value = $banner->target_value;

            if ($type === Banner::TARGET_PRODUCT) {
                $value = $marketProducts->get((int) $value);
            }

            // Tujuan tidak lengkap atau tidak bisa dipetakan: banner jadi informasi saja.
            if ($type !== Banner::TARGET_NONE && blank($value)) {
                $type = Banner::TARGET_NONE;
                $value = null;
            }

            return [
                'banner_id' => $banner->banner_id,
                'title' => $banner->title,
                'image_url' => $disk->url($banner->image),
                'target_type' => $type,
                'target_value' => $type === Banner::TARGET_NONE ? null : (string) $value,
            ];
        })->values();

        return response()->json(['data' => $result]);
    }
}