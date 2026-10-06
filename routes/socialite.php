<?php

declare(strict_types = 1);

use App\Http\Controllers\Api\Auth\GoogleExchangeController;
use App\Http\Controllers\Auth\GoogleAuthController;
use Illuminate\Support\Facades\Route;

Route::get('auth/google/redirect', [GoogleAuthController::class, 'redirect'])
    ->name('auth.google.redirect');

Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])
    ->name('auth.google.callback');

Route::get('api/auth/google/redirect', [GoogleExchangeController::class, 'redirect'])
    ->name('api.auth.google.redirect');

Route::get('api/auth/google/callback', [GoogleExchangeController::class, 'callback'])
    ->name('api.auth.google.callback');
