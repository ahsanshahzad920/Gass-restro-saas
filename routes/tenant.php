<?php

declare(strict_types=1);

use App\Http\Controllers\Site\AssistantController;
use App\Http\Controllers\Site\CartController;
use App\Http\Controllers\Site\CustomerAccountController;
use App\Http\Controllers\Site\CustomerAuthController;
use App\Http\Controllers\Site\MenuLinkController;
use App\Http\Controllers\Site\StaffLoginController;
use App\Http\Controllers\Site\TableMenuController;
use App\Http\Controllers\Site\WebsiteController;
use App\Http\Controllers\Site\WebsiteFormController;
use App\Http\Controllers\Site\WebsiteSeoController;
use App\Http\Middleware\ServeWebsite;
use App\Livewire\Site\CheckoutPage;
use App\Livewire\Site\OnlineOrderPage;
use App\Livewire\Site\OrderStatusPage;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// The back office lives on the central domain. A staff member who opens a /manage/* link on the
// restaurant's own subdomain is sent to the same path on the central panel instead of hitting a 404.
// Scoped to the subdomain host so it never shadows the real panel routes on the central domain itself.
Route::domain('{restaurant}.'.config('dinein.central_domain'))->get('manage/{path?}', function (string $restaurant, ?string $path = null) {
    $port = config('dinein.port');
    $base = config('dinein.scheme').'://'.config('dinein.central_domain').($port ? ':'.$port : '');
    $query = request()->getQueryString();

    return redirect()->away($base.'/manage'.($path !== null && $path !== '' ? '/'.$path : '').($query ? '?'.$query : ''));
})->where('path', '.*')->name('manage.redirect');

// The restaurant's public website (themes). Off: these pages lead to the default online menu.
Route::middleware(ServeWebsite::class)->group(function (): void {
    Route::get('/', [WebsiteController::class, 'home'])->name('home');
    Route::get('about', [WebsiteController::class, 'about'])->name('site.about');
    Route::get('contact', [WebsiteController::class, 'contact'])->name('site.contact');
    Route::get('reservations', [WebsiteController::class, 'reservations'])->name('site.reservations');
    Route::get('gallery', [WebsiteController::class, 'gallery'])->name('site.gallery');
    Route::get('faq', [WebsiteController::class, 'faq'])->name('site.faq');
    Route::get('team', [WebsiteController::class, 'team'])->name('site.team');
    Route::get('blog', [WebsiteController::class, 'blog'])->name('site.blog');
    Route::get('blog/{slug}', [WebsiteController::class, 'post'])->where('slug', '[a-z0-9-]+')->name('site.post');
    Route::get('pages/{slug}', [WebsiteController::class, 'customPage'])->where('slug', '[a-z0-9-]+')->name('site.page');
});
Route::get('sitemap.xml', [WebsiteSeoController::class, 'sitemap'])->name('site.sitemap');
Route::get('robots.txt', [WebsiteSeoController::class, 'robots'])->name('site.robots');
Route::get('llms.txt', [WebsiteSeoController::class, 'llms'])->name('site.llms');

// Website forms: pages are cached HTML, so no CSRF token; anonymous, throttled, with a honeypot.
Route::prefix('site')->name('site.')->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:10,1')->group(function (): void {
    Route::post('reservations', [WebsiteFormController::class, 'reserve'])->name('reservations.store');
    Route::post('contact', [WebsiteFormController::class, 'contact'])->name('contact.store');
    Route::post('newsletter', [WebsiteFormController::class, 'subscribe'])->name('newsletter');
    Route::post('enquiries', [WebsiteFormController::class, 'enquiry'])->name('enquiry');
    Route::post('call-waiter', [WebsiteFormController::class, 'callWaiter'])->name('call-waiter');
});

// Website cart (session): one-tap add, build your own, make it a meal, reorder.
Route::prefix('site/cart')->name('site.cart.')->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:60,1')->group(function (): void {
    Route::post('/', [CartController::class, 'add'])->name('add');
    Route::post('{line}/addon', [CartController::class, 'addon'])->whereNumber('line')->name('addon');
    Route::post('reorder', [CartController::class, 'reorder'])->name('reorder');
    Route::post('set', [CartController::class, 'set'])->name('set');
});
// AI ordering assistant (module "assistant"). CSRF stays on: the widget gets its token from GET.
Route::prefix('site/assistant')->name('site.assistant.')->middleware('module:assistant')->group(function (): void {
    Route::get('/', [AssistantController::class, 'show'])->middleware('throttle:60,1')->name('show');
    Route::post('messages', [AssistantController::class, 'message'])->middleware('throttle:assistant')->name('message');
});

Route::get('t/{token}', TableMenuController::class)->middleware('throttle:60,1')->name('table');
// The menu is the online order page: /menu, /menu/{category} (or an online menu such as late-night).
Route::get('menu', OnlineOrderPage::class)->name('site.menu');
Route::get('menu/{slug}', OnlineOrderPage::class)->where('slug', '[a-z0-9-]+')->name('online-menu');
Route::get('item/{slug}', [MenuLinkController::class, 'item'])->where('slug', '[a-z0-9-]+')->name('site.item');
// The cart is the drawer on the menu page; checkout is its own page.
Route::get('cart', fn () => redirect(route('tenant.site.menu').'#cart'))->name('site.cart');
Route::get('checkout', CheckoutPage::class)->name('site.checkout');
// After checkout: the live order tracker (the random reference is the key).
Route::get('order/{reference}', OrderStatusPage::class)->where('reference', '[0-9A-Za-z-]{6,24}')->middleware('throttle:60,1')->name('site.order');
// Old link: /order (with ?table, ?add, ?cat) is now /menu.
Route::get('order', [MenuLinkController::class, 'order'])->name('order');

// Staff sign-in from the restaurant's own domain (subdomain or custom domain). Credentials are checked
// here; the back office itself opens on the central domain via a signed hand-off (see StaffLoginController).
Route::get('staff-login', [StaffLoginController::class, 'show'])->name('staff.login');
Route::post('staff-login', [StaffLoginController::class, 'login'])->middleware('throttle:login')->name('staff.login.store');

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
    Route::middleware('throttle:30,1')->prefix('account')->name('account.')->group(function (): void {
        Route::post('orders/{reference}/reorder', [CustomerAccountController::class, 'reorder'])->where('reference', '[0-9A-Za-z-]{6,24}')->name('reorder');
        Route::post('reservations/{id}/cancel', [CustomerAccountController::class, 'cancelReservation'])->whereNumber('id')->name('reservations.cancel');
        Route::post('reservations/{id}/change', [CustomerAccountController::class, 'changeReservation'])->whereNumber('id')->name('reservations.change');
        Route::post('profile', [CustomerAccountController::class, 'profile'])->name('profile');
        Route::post('addresses', [CustomerAccountController::class, 'saveAddress'])->name('addresses.store');
        Route::post('addresses/{id}/delete', [CustomerAccountController::class, 'deleteAddress'])->whereNumber('id')->name('addresses.delete');
    });
    Route::post('email/verification-notification', [CustomerAuthController::class, 'resendVerification'])->middleware('throttle:otp')->name('verification.send');
    Route::post('logout', [CustomerAuthController::class, 'logout'])->name('logout');
});
