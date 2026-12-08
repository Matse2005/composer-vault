<?php

use App\Http\Controllers\Api\V1\ComposerAuthController;
use App\Http\Controllers\Api\V1\ComposerRepositoryController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/composer')->middleware('throttle:60,1')->group(function (): void {
    Route::get('packages.json', [ComposerRepositoryController::class, 'packages'])->name('api.v1.composer.packages');
    Route::get('dist/{file}', [ComposerRepositoryController::class, 'dist'])->name('api.v1.composer.dist');
});

Route::prefix('v1')->middleware('vault-api')->group(function (): void {
    Route::get('projects/{slug}/composer-auth', ComposerAuthController::class)
        ->where('slug', '[a-z][a-z0-9-]{1,63}')
        ->name('api.v1.composer-auth');
});
