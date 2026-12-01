<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\CustomerTokenController;
use App\Http\Controllers\Site\ConciergeController;
use Illuminate\Support\Facades\Route;

// Website "What should I eat?" concierge (AI with a rule-based fallback).
Route::post('concierge', ConciergeController::class)->middleware('throttle:concierge')->name('concierge');

Route::post('customer/tokens', [CustomerTokenController::class, 'store'])->middleware('throttle:login')->name('tokens.store');

Route::middleware(['auth:api-customer', 'abilities:customer'])->group(function (): void {
    Route::get('customer/me', [CustomerTokenController::class, 'me'])->name('me');
    Route::delete('customer/tokens/current', [CustomerTokenController::class, 'destroy'])->name('tokens.destroy');
});
