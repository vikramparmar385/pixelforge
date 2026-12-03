<?php

use App\Http\Controllers\GenerationController;
use App\Http\Controllers\PixelforgeWebhookController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// No landing page: send visitors straight to the app (guests end up at login).
Route::redirect('/', '/generations')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // Fortify sends users to /dashboard after login; the generations page is our home.
    Route::redirect('dashboard', '/generations')->name('dashboard');

    Route::get('generations', [GenerationController::class, 'index'])->name('generations.index');
    Route::get('generations/estimate', [GenerationController::class, 'estimate'])->name('generations.estimate');
    Route::post('generations', [GenerationController::class, 'store'])->name('generations.store');
});

// Pixelforge can't send a CSRF token; the request signature is checked instead.
Route::post('webhooks/pixelforge', PixelforgeWebhookController::class)
    ->withoutMiddleware(PreventRequestForgery::class)
    ->name('webhooks.pixelforge');

require __DIR__.'/settings.php';
