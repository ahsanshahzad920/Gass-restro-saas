<?php

declare(strict_types=1);

use App\Http\Controllers\TlsCheckController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCentralContext;
use App\Http\Middleware\EnsureCustomerSessionIsCurrent;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsurePanelUserIsVerified;
use App\Http\Middleware\EnsureStyleguideAccess;
use App\Http\Middleware\EnsureTenantIsLive;
use App\Http\Middleware\EnsureTwoFactorEnrolled;
use App\Http\Middleware\GuardTwoFactorDisable;
use App\Http\Middleware\HandleImpersonation;
use App\Http\Middleware\InitializePanelTenancy;
use App\Http\Middleware\InitializeTenancyByHost;
use App\Http\Middleware\RedirectNonPlatformUsers;
use App\Http\Middleware\ScopeSessionToHost;
use App\Http\Middleware\SetSiteLocale;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Modules\ModuleUpgrade;
use App\Support\Website\Website;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            $central = (string) config('dinein.central_domain');

            Route::domain('www.'.$central)->get('{path?}', fn (Request $request, string $path = '') => redirect()->away(rtrim((string) config('app.url'), '/').'/'.$path, 301))->where('path', '.*');

            Route::domain($central)->middleware('central.edge')->get('internal/tls-check', TlsCheckController::class)->name('tls-check');
            Route::domain($central)->middleware('central.api')->prefix('api/v1')->name('api.')->group(base_path('routes/api-central.php'));
            Route::domain($central)->middleware('central')->group(base_path('routes/central.php'));

            // Every other host is a restaurant. Registered last, so the central domain wins.
            Route::middleware('tenant.api')->prefix('api/v1')->name('tenant.api.')->group(base_path('routes/api-tenant.php'));
            Route::middleware('tenant')->name('tenant.')->group(base_path('routes/tenant.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->group('central', ['web', EnsureCentralContext::class, ScopeSessionToHost::class, HandleImpersonation::class]);
        $middleware->group('central.api', [EnsureCentralContext::class, 'throttle:api', SubstituteBindings::class]);
        // Before Filament's Authenticate, which would answer 403 to a signed-in person without a platform role.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, RedirectNonPlatformUsers::class);
        $middleware->group('central.edge', [EnsureCentralContext::class, 'throttle:tls-check']);
        $middleware->group('tenant', ['web', InitializeTenancyByHost::class, EnsureTenantIsLive::class, ScopeSessionToHost::class, EnsureCustomerSessionIsCurrent::class, SetSiteLocale::class]);
        $middleware->group('tenant.api', [InitializeTenancyByHost::class, EnsureTenantIsLive::class, 'throttle:api', SubstituteBindings::class]);

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'account.active' => EnsureAccountIsActive::class,
            'module' => EnsureModuleEnabled::class,
            'restaurant' => InitializePanelTenancy::class,
            'restaurant.verified' => EnsurePanelUserIsVerified::class,
            'styleguide' => EnsureStyleguideAccess::class,
            'two-factor' => EnsureTwoFactorEnrolled::class,
            'two-factor.keep' => GuardTwoFactorDisable::class,
        ]);

        // The restaurant is known before cookies, sessions, limits, sign in and route models.
        $middleware->prependToPriorityList(before: EncryptCookies::class, prepend: InitializeTenancyByHost::class);
        $middleware->prependToPriorityList(before: EncryptCookies::class, prepend: EnsureCentralContext::class);
        $middleware->appendToPriorityList(after: InitializeTenancyByHost::class, append: EnsureTenantIsLive::class);
        $middleware->appendToPriorityList(after: StartSession::class, append: HandleImpersonation::class);
        $middleware->appendToPriorityList(after: StartSession::class, append: EnsureCustomerSessionIsCurrent::class);
        $middleware->appendToPriorityList(after: StartSession::class, append: ScopeSessionToHost::class);
        // An ended account or session is dealt with before anything else is decided about it.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureAccountIsActive::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsurePanelUserIsVerified::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureTwoFactorEnrolled::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: InitializePanelTenancy::class);

        $middleware->redirectGuestsTo(fn (Request $request): string => tenant() === null ? route('login') : route('tenant.login'));
        $middleware->redirectUsersTo(fn (Request $request): string => tenant() === null ? route('dashboard') : route('tenant.account'));

        // Never trust a forwarded host: the host decides which restaurant is served.
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never echo a secret back into a validation-error flash (owner's Anthropic key, passwords).
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'api_key', 'apiKey', 'anthropic_api_key']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A restaurant with its website on shows the 404 in its own theme.
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => Website::notFound($request));

        // Server errors on a restaurant site: the restaurant-branded page (never with debug details).
        $exceptions->respond(fn (Response $response, Throwable $e, Request $request) => $response->getStatusCode() === 500 && ! config('app.debug')
            ? (Website::errorPage($request, $response->getStatusCode()) ?? $response) : $response);

        // A back-office page whose module is not in the restaurant's plan: an upgrade page, not a bare 403.
        $exceptions->render(fn (HttpExceptionInterface $e, Request $request) => $e->getStatusCode() === 403
            && is_string($module = $request->attributes->get('module_off')) && ! $request->expectsJson()
            ? ModuleUpgrade::response($module) : null);

        // A platform admin opening a restaurant's back office has no membership there: instead of a bare
        // 403, offer the existing "view as owner" flow (impersonation stays the only way in — no bypass).
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            $user = $request->user();
            if ($e->getStatusCode() !== 403 || $request->expectsJson() || ! $request->is('manage/*')
                || ! $user instanceof User || $user->platformRole() === null) {
                return null;
            }
            $slug = explode('/', $request->path())[1] ?? null;
            $tenant = $slug === null ? null : Tenant::query()->where('slug', $slug)->first();

            return $tenant === null ? null : response()->view('errors.platform-restaurant', [
                'tenant' => $tenant,
                'impersonateUrl' => url('/admin/tenants/'.$tenant->ulid),
            ], 403);
        });
    })->create();
