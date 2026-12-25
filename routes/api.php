<?php

use App\Http\Controllers\Api\V1\BookerAuthController;
use App\Http\Controllers\Api\V1\BookerBookingController;
use App\Http\Controllers\Api\V1\BookerCatalogController;
use App\Http\Controllers\Api\V1\BookerDashboardController;
use App\Http\Controllers\Api\V1\BookerLocationController;
use App\Http\Controllers\Api\V1\BookerVisitController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [BookerAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [BookerAuthController::class, 'me']);
        Route::post('/auth/logout', [BookerAuthController::class, 'logout']);

        Route::get('/dashboard', [BookerDashboardController::class, 'summary']);

        Route::get('/customers', [BookerCatalogController::class, 'customers']);
        Route::post('/customers', [BookerCatalogController::class, 'storeCustomer']);
        Route::get('/customers/{id}', [BookerCatalogController::class, 'customerShow']);
        Route::post('/customers/{id}/geotag', [BookerCatalogController::class, 'geotag']);

        Route::get('/products', [BookerCatalogController::class, 'products']);

        Route::get('/bookings', [BookerBookingController::class, 'index']);
        Route::get('/bookings/{id}', [BookerBookingController::class, 'show']);
        Route::post('/bookings', [BookerBookingController::class, 'store']);
        Route::put('/bookings/{id}', [BookerBookingController::class, 'update']);

        Route::get('/visits', [BookerVisitController::class, 'index']);
        Route::post('/visits', [BookerVisitController::class, 'store']);

        Route::post('/location/ping', [BookerLocationController::class, 'ping']);
        Route::get('/location/live', [BookerLocationController::class, 'live']);
    });
});
