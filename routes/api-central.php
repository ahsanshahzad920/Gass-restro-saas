<?php

declare(strict_types=1);

use App\Http\Controllers\Api\PrintAgentController;
use App\Http\Controllers\Api\V1\PlatformTokenController;
use Illuminate\Support\Facades\Route;

Route::get('print-agent/jobs', [PrintAgentController::class, 'jobs'])->name('print-agent.jobs');
Route::post('print-agent/jobs/{job}', [PrintAgentController::class, 'report'])->whereNumber('job')->name('print-agent.report');
Route::post('auth/tokens', [PlatformTokenController::class, 'store'])->middleware('throttle:login')->name('tokens.store');

Route::middleware(['auth:api', 'account.active', 'abilities:platform'])->group(function (): void {
    Route::get('me', [PlatformTokenController::class, 'me'])->name('me');
    Route::delete('auth/tokens/current', [PlatformTokenController::class, 'destroy'])->name('tokens.destroy');
});
