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
use App\Http\Controllers\Api\Customer\CheckoutCapacityController;
use App\Http\Controllers\Api\Customer\CartController;
use App\Http\Controllers\Api\Customer\CheckoutVoucherController;
use App\Http\Controllers\Api\Customer\CheckoutShippingController;
use App\Http\Controllers\Api\Driver\AvailabilityController;
use App\Http\Controllers\Api\Driver\DeliveryController;
use App\Http\Controllers\Api\Driver\DeliveryOrderController;
use App\Http\Controllers\Api\Driver\DocumentController;
use App\Http\Controllers\Api\Driver\IncomeController;
use App\Http\Controllers\Api\Driver\LocationController;
use App\Http\Controllers\Api\Driver\MasterController;
use App\Http\Controllers\Api\Driver\MediaController;
use App\Http\Controllers\Api\Driver\OrderBatchController;
use App\Http\Controllers\Api\Driver\ProfileController;
use App\Http\Controllers\Api\Driver\RegistrationController;
use App\Http\Controllers\Api\Driver\SopController;
use App\Http\Controllers\Api\Driver\StatusController;
use App\Http\Controllers\Api\Driver\WalletController;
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
        Route::get('/favorites/products', [FavoriteController::class, 'products']);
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

        // ======================== Checkout =========================
        Route::post('/checkout/voucher', CheckoutVoucherController::class)
            ->withoutMiddleware('cegah.ganda');
        Route::get('/checkout/capacity', [CheckoutCapacityController::class, 'show']);
        Route::post('/checkout/shipping', CheckoutShippingController::class)
            ->withoutMiddleware('cegah.ganda');
        Route::post('/checkout/capacity', [CheckoutCapacityController::class, 'check'])
            ->withoutMiddleware('cegah.ganda');

        // ======================== Cart =========================
        Route::get('/cart', [CartController::class, 'index']);
        Route::post('/cart/items', [CartController::class, 'store']);
        Route::patch('/cart/items/{item}', [CartController::class, 'update'])
            ->whereNumber('item')->withoutMiddleware('cegah.ganda');
        Route::delete('/cart/items/{item}', [CartController::class, 'destroy'])
            ->whereNumber('item')->withoutMiddleware('cegah.ganda');
    });
});

// ============================ Driver routes (Legacy - Disabled) ============================
// Route::prefix('driver')->group(function () {
//     Route::post('/register', [DriverAuthController::class, 'register']);
//     Route::post('/login', [DriverAuthController::class, 'login']);
//
//     Route::middleware('auth:sanctum')->group(function () {
//         Route::get('/me', [DriverAuthController::class, 'me']);
//         Route::post('/documents', [DocumentController::class, 'update']);
//         Route::post('/logout', [DriverAuthController::class, 'logout']);
//
//         Route::middleware(['driver.approved', 'cegah.ganda:3'])->group(function () {
//             Route::patch('/availability', [AvailabilityController::class, 'update']);
//             Route::put('/location', [LocationController::class, 'update'])->withoutMiddleware('cegah.ganda');
//
//             Route::get('/deliveries/current', [DeliveryController::class, 'current']);
//             Route::get('/deliveries/history', [DeliveryController::class, 'history']);
//             Route::post('/deliveries/{delivery}/start', [DeliveryController::class, 'start']);
//
//             Route::post('/delivery-orders/{deliveryOrder}/accept', [DeliveryOrderController::class, 'accept']);
//             Route::post('/delivery-orders/{deliveryOrder}/reject', [DeliveryOrderController::class, 'reject']);
//             Route::post('/delivery-orders/{deliveryOrder}/complete', [DeliveryOrderController::class, 'complete']);
//         });
//     });
// });

Route::prefix('admin')->middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::get('/drivers', [DriverVerificationController::class, 'index']);
    Route::get('/drivers/{driverProfile}', [DriverVerificationController::class, 'show']);
    Route::post('/drivers/{driverProfile}/approve', [DriverVerificationController::class, 'approve']);
    Route::post('/drivers/{driverProfile}/reject', [DriverVerificationController::class, 'reject']);
});

// ============================ Mobile V1 routes ============================

Route::prefix('v1')->group(function () {
    Route::post('/media/upload', [MediaController::class, 'upload']);

    Route::prefix('master')->group(function () {
        Route::get('/regions', [MasterController::class, 'regions']);
        Route::get('/vehicle-config', [MasterController::class, 'vehicleConfig']);
    });

    Route::prefix('auth')->group(function () {
        Route::post('/otp/request', [DriverAuthController::class, 'requestOtp']);
        Route::post('/otp/verify', [DriverAuthController::class, 'verifyOtp']);
        Route::post('/refresh', [DriverAuthController::class, 'refresh']);

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/pin', [DriverAuthController::class, 'savePin']);
            Route::post('/logout', [DriverAuthController::class, 'logoutMobile']);
        });
    });

    Route::post('/driver/registration', [RegistrationController::class, 'store']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::prefix('driver')->group(function () {
            Route::get('/registration/status', [RegistrationController::class, 'status']);
            Route::post('/registration/revision', [RegistrationController::class, 'revision']);

            Route::get('/sop', [SopController::class, 'index']);
            Route::post('/sop/acknowledge', [SopController::class, 'acknowledge']);

            Route::get('/profile', [ProfileController::class, 'show']);
            Route::patch('/profile', [ProfileController::class, 'update']);

            Route::middleware('driver.approved')->group(function () {
                Route::patch('/status', [StatusController::class, 'updateStatus']);
                Route::post('/location', [StatusController::class, 'updateLocation']);

                Route::get('/income/summary', [IncomeController::class, 'summary']);
                Route::get('/income/history', [IncomeController::class, 'history']);
                Route::get('/income/history/{id}', [IncomeController::class, 'show']);
                Route::get('/orders/history', [IncomeController::class, 'orderHistory']);

                Route::get('/wallet', [WalletController::class, 'show']);
                Route::get('/wallet/transactions', [WalletController::class, 'transactions']);
                Route::post('/wallet/topup', [WalletController::class, 'topup']);
                Route::get('/wallet/topup/{txId}/status', [WalletController::class, 'topupStatus']);
                Route::post('/wallet/bank-lookup', [WalletController::class, 'bankLookup']);
                Route::post('/wallet/transfer', [WalletController::class, 'transfer']);

                Route::patch('/preferences', [ProfileController::class, 'updatePreferences']);
                Route::patch('/vehicle', [ProfileController::class, 'updateVehicle']);
                Route::post('/profile/sim-update', [ProfileController::class, 'requestSimUpdate']);
                Route::post('/profile/vehicle-year-update', [ProfileController::class, 'requestVehicleYearUpdate']);
            });
        });

        Route::middleware('driver.approved')->prefix('orders')->group(function () {
            Route::get('/active', [OrderBatchController::class, 'active']);
            Route::post('/batches/{batchId}/accept', [OrderBatchController::class, 'accept']);
            Route::post('/batches/{batchId}/reject', [OrderBatchController::class, 'reject']);
            Route::post('/{orderId}/pickup-proof', [OrderBatchController::class, 'pickupProof']);
            Route::patch('/batches/{batchId}/delivering', [OrderBatchController::class, 'delivering']);
            Route::post('/{orderId}/complete', [OrderBatchController::class, 'complete']);
        });
    });
});
