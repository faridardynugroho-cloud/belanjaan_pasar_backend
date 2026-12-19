<?php

use App\Http\Controllers\Api\Admin\DriverVerificationController;
use App\Http\Controllers\Api\Catalog\BannerController;
use App\Http\Controllers\Api\Catalog\CategoryController;
use App\Http\Controllers\Api\Catalog\ProductController;
use App\Http\Controllers\Api\Customer\FavoriteController;
use App\Http\Controllers\Api\Customer\PoinController;
use App\Http\Controllers\Api\Customer\VoucherController;
use App\Http\Controllers\Api\Driver\AuthController as DriverAuthController;
use App\Http\Controllers\Api\Customer\AuthController as CustomerAuthController;
use App\Http\Controllers\Api\Customer\AddressController as CustomerAddressController;
use App\Http\Controllers\Api\Catalog\ProductReviewController;
use App\Http\Controllers\Api\Driver\AvailabilityController;
use App\Http\Controllers\Api\Driver\DeliveryController;
use App\Http\Controllers\Api\Driver\DeliveryOrderController;
use App\Http\Controllers\Api\Driver\LocationController;
use App\Http\Controllers\Api\Location\LocationCheckController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// ============================ Location Check ============================
Route::post('/location/check', LocationCheckController::class)
    ->middleware('throttle:30,1')
    ->name('location.check');

// ============================ Customer routes ==========================
Route::prefix('customer')->group(function () {

    // ======================== Registration & Authentication =========================
    Route::post('/register', [CustomerAuthController::class, 'register'])->middleware(['throttle:10,1', 'cegah.ganda:3']);
    Route::post('/otp/verify', [CustomerAuthController::class, 'verifyOtp'])->middleware(['throttle:10,1', 'cegah.ganda:3']);
    Route::post('/otp/resend', [CustomerAuthController::class, 'resendOtp'])->middleware(['throttle:10,1', 'cegah.ganda:3']);
    Route::post('/login', [CustomerAuthController::class, 'login'])->middleware(['throttle:10,1', 'cegah.ganda:3']);
    Route::post('/google', [CustomerAuthController::class, 'google'])->middleware(['throttle:10,1', 'cegah.ganda:3']);
    Route::post('/password/forgot', [CustomerAuthController::class, 'forgotPassword'])->middleware(['throttle:5,1', 'cegah.ganda:3']);
    Route::post('/password/check', [CustomerAuthController::class, 'checkResetCode'])->middleware(['throttle:10,1', 'cegah.ganda:3']);
    Route::post('/password/reset', [CustomerAuthController::class, 'resetPassword'])->middleware(['throttle:10,1', 'cegah.ganda:3']);

    Route::middleware(['auth:sanctum', 'customer', 'cegah.ganda:3'])->group(function () {

        // ======================== Login & Logout =========================
        Route::get('/me', [CustomerAuthController::class, 'me']);
        Route::post('/logout', [CustomerAuthController::class, 'logout']);

        // ======================== Catalog =========================
        Route::prefix('catalog')->name('catalog.')->group(function () {
            Route::get('/banners', [BannerController::class, 'index'])->name('banners.index');
            Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::get('/products', [ProductController::class, 'index'])->name('products.index');
            Route::get('/products/{marketProduct}', [ProductController::class, 'show'])->name('products.show');
            Route::get('/products/{marketProduct}/reviews', [ProductReviewController::class, 'index'])->name('products.reviews.index'); // <- baris baru
        });

        // ======================== Addresses =========================
        Route::get('/addresses', [CustomerAddressController::class, 'index']);
        Route::post('/addresses', [CustomerAddressController::class, 'store']);
        Route::get('/addresses/{address}', [CustomerAddressController::class, 'show'])->whereNumber('address');
        Route::put('/addresses/{address}', [CustomerAddressController::class, 'update'])->whereNumber('address');
        Route::delete('/addresses/{address}', [CustomerAddressController::class, 'destroy'])->whereNumber('address');
        Route::patch('/addresses/{address}/default', [CustomerAddressController::class, 'setDefault'])->whereNumber('address');

        // ======================== Favorites =========================
        // Idempotent, jadi dikeluarkan dari cegah.ganda (supaya toggle cepat tidak kena 409)
        Route::get('/favorites', [FavoriteController::class, 'index']);
        Route::put('/favorites/{product}', [FavoriteController::class, 'store'])
            ->whereNumber('product')->withoutMiddleware('cegah.ganda');
        Route::delete('/favorites/{product}', [FavoriteController::class, 'destroy'])
            ->whereNumber('product')->withoutMiddleware('cegah.ganda');

        // ======================== Points =========================
        Route::get('/points', [PoinController::class, 'show']);
        Route::get('/points/history', [PoinController::class, 'history']);
        Route::post('/points/claim', [PoinController::class, 'claim']);

        // ======================== Vouchers =========================
        Route::get('/vouchers', [VoucherController::class, 'index']);
        Route::get('/vouchers/mine', [VoucherController::class, 'mine']);
        Route::post('/vouchers/{voucher}/redeem', [VoucherController::class, 'redeem'])->whereNumber('voucher');
    });
});

// ============================ Driver routes ============================
Route::prefix('driver')->group(function () {
    Route::post('/register', [DriverAuthController::class, 'register']);
    Route::post('/login', [DriverAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [DriverAuthController::class, 'me']);
        Route::post('/logout', [DriverAuthController::class, 'logout']);

        Route::middleware(['driver.approved', 'cegah.ganda:3'])->group(function () {
            Route::patch('/availability', [AvailabilityController::class, 'update']);
            Route::put('/location', [LocationController::class, 'update'])->withoutMiddleware('cegah.ganda');

            Route::get('/deliveries/current', [DeliveryController::class, 'current']);
            Route::get('/deliveries/history', [DeliveryController::class, 'history']);
            Route::post('/deliveries/{delivery}/start', [DeliveryController::class, 'start']);

            Route::post('/delivery-orders/{deliveryOrder}/accept', [DeliveryOrderController::class, 'accept']);
            Route::post('/delivery-orders/{deliveryOrder}/reject', [DeliveryOrderController::class, 'reject']);
            Route::post('/delivery-orders/{deliveryOrder}/complete', [DeliveryOrderController::class, 'complete']);
        });
    });
});

Route::prefix('admin')->middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::get('/drivers', [DriverVerificationController::class, 'index']);
    Route::get('/drivers/{driverProfile}', [DriverVerificationController::class, 'show']);
    Route::post('/drivers/{driverProfile}/approve', [DriverVerificationController::class, 'approve']);
    Route::post('/drivers/{driverProfile}/reject', [DriverVerificationController::class, 'reject']);
});
