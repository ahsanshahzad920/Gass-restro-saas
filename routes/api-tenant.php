<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\CustomerTokenController;
use Illuminate\Support\Facades\Route;

Route::post('customer/tokens', [CustomerTokenController::class, 'store'])->middleware('throttle:login')->name('tokens.store');

Route::middleware(['auth:api-customer', 'abilities:customer'])->group(function (): void {
    Route::get('customer/me', [CustomerTokenController::class, 'me'])->name('me');
    Route::delete('customer/tokens/current', [CustomerTokenController::class, 'destroy'])->name('tokens.destroy');
});
