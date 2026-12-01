<?php

declare(strict_types=1);

use App\Http\Controllers\Site\CustomerAuthController;
use App\Http\Controllers\Site\TableMenuController;
use App\Livewire\Site\OnlineOrderPage;
use Illuminate\Support\Facades\Route;

Route::view('/', 'tenant.home')->name('home');
Route::get('t/{token}', TableMenuController::class)->middleware('throttle:60,1')->name('table');
Route::get('order', OnlineOrderPage::class)->name('order');
Route::get('menu/{slug}', OnlineOrderPage::class)->name('online-menu');

Route::middleware('guest:customer')->group(function (): void {
    Route::get('login', [CustomerAuthController::class, 'showLogin'])->name('login');
    Route::post('login', [CustomerAuthController::class, 'login'])->middleware('throttle:login')->name('login.store');
    Route::get('register', [CustomerAuthController::class, 'showRegister'])->name('register');
    Route::post('register', [CustomerAuthController::class, 'register'])->middleware('throttle:register')->name('register.store');
    Route::get('forgot-password', [CustomerAuthController::class, 'showForgot'])->name('password.request');
    Route::post('forgot-password', [CustomerAuthController::class, 'sendResetLink'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('reset-password/{token}', [CustomerAuthController::class, 'showReset'])->name('password.reset');
    Route::post('reset-password', [CustomerAuthController::class, 'reset'])->middleware('throttle:password-reset')->name('password.update');
});

Route::get('email/verify/{customer}/{hash}', [CustomerAuthController::class, 'verify'])
    ->middleware(['signed:relative', 'throttle:6,1'])->name('verification.verify');

Route::middleware('auth:customer')->group(function (): void {
    Route::get('account', [CustomerAuthController::class, 'account'])->name('account');
    Route::post('email/verification-notification', [CustomerAuthController::class, 'resendVerification'])->middleware('throttle:otp')->name('verification.send');
    Route::post('logout', [CustomerAuthController::class, 'logout'])->name('logout');
});
