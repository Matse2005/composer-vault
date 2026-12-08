<?php

use App\Http\Controllers\Api\V1\ComposerAuthController;
use App\Http\Controllers\Api\V1\DeviceAuthorizationController;
use App\Http\Controllers\Api\V1\SessionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/device')->middleware('throttle:device-login')->group(function (): void {
    Route::post('authorize', [DeviceAuthorizationController::class, 'start'])->name('api.v1.device.authorize');
    Route::post('token', [DeviceAuthorizationController::class, 'token'])->name('api.v1.device.token');
});

Route::prefix('v1')->middleware('vault-api')->group(function (): void {
    Route::get('projects/{slug}/composer-auth', ComposerAuthController::class)
        ->where('slug', '[a-z][a-z0-9-]{1,63}')
        ->name('api.v1.composer-auth');

    Route::delete('session', [SessionController::class, 'destroy'])->name('api.v1.session.destroy');
});
