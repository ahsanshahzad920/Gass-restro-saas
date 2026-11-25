<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\PlatformTokenController;
use Illuminate\Support\Facades\Route;

Route::post('auth/tokens', [PlatformTokenController::class, 'store'])->middleware('throttle:login')->name('tokens.store');

Route::middleware(['auth:api', 'account.active', 'abilities:platform'])->group(function (): void {
    Route::get('me', [PlatformTokenController::class, 'me'])->name('me');
    Route::delete('auth/tokens/current', [PlatformTokenController::class, 'destroy'])->name('tokens.destroy');
});
