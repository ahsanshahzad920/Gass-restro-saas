<?php

declare(strict_types=1);

use App\Http\Controllers\Account\ExportDownloadController;
use App\Http\Controllers\Account\InvitationController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\RestaurantController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Billing\CheckoutReturnController;
use App\Http\Controllers\Billing\InvoiceController;
use App\Http\Controllers\Billing\WebhookController as BillingWebhookController;
use App\Http\Controllers\BrowserTestLoginController;
use App\Http\Controllers\BrowserTimezoneController;
use App\Http\Controllers\ContactRequestController;
use App\Http\Controllers\RestaurantPaymentWebhookController;
use App\Http\Controllers\UberDirectWebhookController;
use App\Http\Controllers\DeliveryWebhookController;
use App\Http\Controllers\PlatformSeoController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\Panel\DashboardController;
use App\Http\Controllers\Panel\DomainController;
use App\Http\Controllers\Panel\StaffController;
use App\Http\Controllers\PlatformAccountController;
use App\Http\Controllers\StyleguideController;
use App\Http\Controllers\ThemePreviewController;
use App\Http\Middleware\MaintenanceWindows;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\ConfirmablePasswordController;
use Laravel\Fortify\Http\Controllers\ConfirmedTwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\EmailVerificationNotificationController;
use Laravel\Fortify\Http\Controllers\EmailVerificationPromptController;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Controllers\RecoveryCodeController;
use Laravel\Fortify\Http\Controllers\RegisteredUserController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\VerifyEmailController;

// The SaaS landing page, blog and plain pages (Platform > Website).
Route::get('/', [LandingController::class, 'home'])->middleware(MaintenanceWindows::class.':landing')->name('home');
Route::get('blog', [LandingController::class, 'blog'])->middleware(MaintenanceWindows::class.':landing')->name('blog');
Route::get('blog/{slug}', [LandingController::class, 'post'])->middleware(MaintenanceWindows::class.':landing')->where('slug', '[a-z0-9-]+')->name('blog.post');
Route::view('signup', 'landing.signup')->middleware(MaintenanceWindows::class.':landing')->name('signup');
Route::post('contact', [ContactRequestController::class, 'store'])->middleware('throttle:5,60')->name('contact.store');
Route::post('announcements/{announcement}/read', [ContactRequestController::class, 'read'])->middleware(['auth:web', 'throttle:60,1'])->whereNumber('announcement')->name('announcements.read');
// One sign-in page: /login (it routes each person by role afterwards). The old finder link redirects.
Route::permanentRedirect('log-in', '/login')->name('login.finder');
Route::get('admin/login', [LoginController::class, 'platform'])->name('platform.login');

// Platform team: accept an invite (signed + one-time token), and log in as another platform user.
Route::middleware(['signed', 'throttle:20,1'])->group(function (): void {
    Route::get('platform/invite/{user}/{token}', [PlatformAccountController::class, 'showInvite'])->name('platform.invite');
    Route::post('platform/invite/{user}/{token}', [PlatformAccountController::class, 'acceptInvite'])->name('platform.invite.accept');
});
Route::middleware(['auth:web', 'throttle:20,1'])->group(function (): void {
    Route::get('platform/impersonate/{user}', [PlatformAccountController::class, 'impersonate'])->middleware('signed')->name('platform.impersonate');
    Route::post('platform/impersonate/stop', [PlatformAccountController::class, 'stopImpersonating'])->name('platform.impersonate.stop');
    Route::post('account/browser-timezone', BrowserTimezoneController::class)->name('account.browser-timezone');
});
Route::get('sitemap.xml', [PlatformSeoController::class, 'sitemap'])->name('platform.sitemap');
Route::get('robots.txt', [PlatformSeoController::class, 'robots'])->name('platform.robots');
Route::get('llms.txt', [PlatformSeoController::class, 'llms'])->name('platform.llms');
// Platform pages: the legal and company pages live at the top level (/privacy); any other page at /p/{slug}.
Route::get('{slug}', [LandingController::class, 'page'])->whereIn('slug', LandingController::TOP_LEVEL_PAGES)->middleware(MaintenanceWindows::class.':landing')->name('page');
Route::get('p/{slug}', [LandingController::class, 'otherPage'])->where('slug', '[a-z0-9-]+')->name('page.other');
// Landing sections have no pages of their own: these open the section on the home page.
foreach (['features', 'templates', 'pricing'] as $section) {
    Route::permanentRedirect($section, '/#'.$section);
}

Route::middleware('styleguide')->group(function (): void {
    Route::post('styleguide/echo', [StyleguideController::class, 'echo'])->name('styleguide.echo');
    Route::get('styleguide/{page?}', [StyleguideController::class, 'show'])->name('styleguide');
});

Route::middleware('guest:web')->group(function (): void {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:register')->name('register.store');
    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:password-reset')->name('password.update');
    Route::get('two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'create'])->name('two-factor.login');
    Route::post('two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'store'])->middleware('throttle:two-factor')->name('two-factor.login.store');
});

Route::middleware(['signed', 'throttle:invitation'])->group(function (): void {
    Route::get('invitations/{invitation}', [InvitationController::class, 'show'])->whereNumber('invitation')->name('invitations.show');
    Route::post('invitations/{invitation}', [InvitationController::class, 'store'])->whereNumber('invitation')->name('invitations.accept');
});

Route::middleware(['auth:web', 'auth.session', 'account.active'])->group(function (): void {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('email/verify', [EmailVerificationPromptController::class, '__invoke'])->name('verification.notice');
    Route::get('email/verify/{id}/{hash}', [VerifyEmailController::class, '__invoke'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])->middleware('throttle:otp')->name('verification.send');

    Route::get('user/confirm-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');
    Route::post('user/confirm-password', [ConfirmablePasswordController::class, 'store'])->middleware('throttle:two-factor')->name('password.confirm.store');

    Route::middleware(['verified', 'password.confirm'])->group(function (): void {
        Route::get('account/security', [SecurityController::class, 'show'])->name('security');
        Route::post('user/two-factor-authentication', [TwoFactorAuthenticationController::class, 'store'])->name('two-factor.enable');
        Route::delete('user/two-factor-authentication', [TwoFactorAuthenticationController::class, 'destroy'])->middleware('two-factor.keep')->name('two-factor.disable');
        Route::post('user/confirmed-two-factor-authentication', [ConfirmedTwoFactorAuthenticationController::class, 'store'])->middleware('throttle:two-factor')->name('two-factor.confirm');
        Route::post('user/two-factor-recovery-codes', [RecoveryCodeController::class, 'store'])->name('two-factor.regenerate-recovery-codes');
    });

    Route::get('exports/{export}/download', ExportDownloadController::class)->middleware('signed')->name('exports.download');

    Route::post('impersonation/stop', [RestaurantController::class, 'stopImpersonating'])->name('impersonation.stop');

    Route::middleware(['verified', 'two-factor'])->group(function (): void {
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // The original admin screens (backups, two-factor resets, approval setting) live under /admin/tools; the Platform panel owns /admin.
        Route::prefix('admin/tools')->name('admin.')->middleware('can:platform.admin')->group(function (): void {
            // Retired: the Platform panel owns restaurants. Old links redirect there.
            Route::redirect('/', '/admin/tenants')->name('restaurants');
            Route::get('users', [UserController::class, 'index'])->name('users');
            Route::get('backups', [BackupController::class, 'index'])->name('backups');
            Route::post('backups', [BackupController::class, 'store'])->middleware('throttle:6,1')->name('backups.store');
            Route::post('backups/{backup}/restore', [BackupController::class, 'restore'])->middleware(['password.confirm', 'throttle:3,1'])->name('backups.restore');
            Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
            Route::post('users/{user}/reset-two-factor', [UserController::class, 'resetTwoFactor'])->middleware('throttle:two-factor')->name('users.reset-two-factor');
            Route::get('restaurants/{restaurant}', fn (string $restaurant) => redirect()->to('/admin/tenants/'.$restaurant))->name('restaurants.show');
        });
    });

    // Not behind "verified" or "two-factor" while impersonating: those belong to the owner.
    Route::prefix('manage/{restaurant}')->name('panel.')->middleware(['restaurant.verified', 'two-factor', 'restaurant'])->group(function (): void {
        // The status page (suspended, waiting for review, no plan yet); it opens the back office when there is nothing to sort out.
        Route::get('welcome', [DashboardController::class, 'home'])->name('home');
        Route::post('resubmit', [DashboardController::class, 'resubmit'])->name('resubmit');

        Route::middleware('can:staff.manage')->group(function (): void {
            Route::post('staff/invitations', [StaffController::class, 'invite'])->middleware('throttle:invite-send')->name('staff.invite');
            Route::delete('staff/invitations/{invitation}', [StaffController::class, 'revoke'])->name('staff.revoke');
            Route::put('staff/{membership}', [StaffController::class, 'toggle'])->name('staff.toggle');
            Route::put('staff-security', [StaffController::class, 'security'])->name('staff.security');
        });

        Route::middleware('can:domains.manage')->group(function (): void {
            Route::get('domains', [DomainController::class, 'index'])->name('domains');
            Route::post('domains', [DomainController::class, 'store'])->middleware('throttle:domain-check')->name('domains.store');
            Route::post('domains/{domain}/check', [DomainController::class, 'check'])->middleware('throttle:domain-check')->name('domains.check');
            Route::put('domains/{domain}/primary', [DomainController::class, 'primary'])->name('domains.primary');
            Route::delete('domains/{domain}', [DomainController::class, 'destroy'])->name('domains.destroy');
        });
    });
});

// Browser tests only: never registered unless the Playwright server sets DINEIN_BROWSER_LOGIN.
if (config('dinein.browser_login') === true && app()->environment('local', 'testing')) {
    Route::middleware('throttle:60,1')->get('_browser/login', BrowserTestLoginController::class);
}

// Website theme preview images for the Appearance screen.
Route::get('website-themes/{theme}/preview', ThemePreviewController::class)->where('theme', '[a-z0-9-]+')->name('website.theme-preview');

// Delivery apps post here. Signed per integration; no session or CSRF token.
Route::post('webhooks/delivery/{integration}', DeliveryWebhookController::class)
    ->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:120,1')->name('webhooks.delivery');

// Website delivery: courier updates from the restaurant's own Uber Direct account.
Route::post('webhooks/uber-direct/{ulid}', UberDirectWebhookController::class)->where('ulid', '[0-9A-Za-z]{26}')
    ->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:240,1')->name('webhooks.uber-direct');

// Restaurant online orders: events from each restaurant's OWN Stripe / PayPal account.
Route::post('webhooks/{gateway}/{ulid}', RestaurantPaymentWebhookController::class)->whereIn('gateway', ['stripe', 'paypal'])->where('ulid', '[0-9A-Za-z]{26}')
    ->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:240,1')->name('webhooks.restaurant');

// Subscription billing: provider webhooks (verified per gateway), signed invoice PDFs and the checkout return.
Route::post('webhooks/billing/{gateway}', BillingWebhookController::class)
    ->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:240,1')->whereIn('gateway', ['stripe', 'paypal'])->name('webhooks.billing');
Route::get('billing/invoices/{invoice}', InvoiceController::class)->middleware(['signed', 'throttle:60,1'])->name('billing.invoice');
Route::get('billing/return/{subscription}', CheckoutReturnController::class)->middleware(['auth:web', 'throttle:30,1'])->name('billing.return');

// Old back-office links (one prefix now: /manage/{restaurant}). GET only; forms post to the new paths.
Route::get('dashboard/{restaurant}/{path?}', fn (string $restaurant, ?string $path = null) => redirect('/manage/'.$restaurant.'/'.($path ?? 'welcome'), 301))
    ->where(['restaurant' => '[a-z0-9-]+', 'path' => '.*'])->name('panel.legacy');
