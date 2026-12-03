<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use MohamadZatar\Nafath\Laravel\Http\Controllers\NafathCallbackController;

/*
 * Provider callback endpoint. Loaded only when nafath.routes.enabled is true; the prefix,
 * middleware and accepted drivers come from config. Providers cannot send a CSRF token,
 * so CSRF protection is excluded even if the "web" group is configured.
 */
Route::post('/callback/{driver}', NafathCallbackController::class)
    ->where('driver', '[a-z0-9_-]+')
    ->name('nafath.callback')
    ->withoutMiddleware(array_values(array_filter([
        'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken',
        'Illuminate\Foundation\Http\Middleware\VerifyCsrfToken',
    ], 'class_exists')));
