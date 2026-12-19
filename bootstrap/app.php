<?php

use App\Exceptions\DeliveryRuleException;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureApprovedDriver;
use App\Http\Middleware\EnsureCustomer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\CegahRequestGanda;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['middleware' => ['auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'driver.approved' => EnsureApprovedDriver::class,
            'admin' => EnsureAdmin::class,
            'customer' => EnsureCustomer::class,
            'cegah.ganda' => CegahRequestGanda::class,
        ]);

        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (DeliveryRuleException $e, Request $request) {
            if ($request->is('api/v1/*')) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => $e->errorCode,
                        'message' => $e->getMessage(),
                    ],
                ], $e->httpStatus);
            }

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'error_code' => $e->errorCode,
                    'message' => $e->getMessage(),
                ], $e->httpStatus);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/v1/*')) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'VALIDATION_ERROR',
                        'message' => $e->validator->errors()->first(),
                        'fields' => $e->errors(),
                    ],
                ], 422);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/v1/*')) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'UNAUTHENTICATED',
                        'message' => 'Sesi login tidak valid atau telah berakhir.',
                    ],
                ], 401);
            }
        });
    })->create();
