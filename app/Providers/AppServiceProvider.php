<?php

declare(strict_types=1);

namespace App\Providers;

use App\Billing\PlanLimits;
use App\Events\Orders\OrderCompleted;
use App\Events\Orders\OrderPlaced;
use App\Events\Orders\OrderRefunded;
use App\Events\Orders\OrderStatusChanged;
use App\Events\Orders\PaymentCaptured;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCentralContext;
use App\Http\Middleware\EnsureCustomerSessionIsCurrent;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsurePanelUserIsVerified;
use App\Http\Middleware\EnsureStyleguideAccess;
use App\Http\Middleware\EnsureTenantIsLive;
use App\Http\Middleware\EnsureTwoFactorEnrolled;
use App\Http\Middleware\HandleImpersonation;
use App\Http\Middleware\InitializePanelTenancy;
use App\Http\Middleware\InitializeTenancyByHost;
use App\Http\Middleware\ScopeSessionToHost;
use App\Listeners\Delivery\PushDeliveryStatus;
use App\Listeners\DispatchUberDirect;
use App\Listeners\Growth\RewardCompletedOrders;
use App\Listeners\Inventory\DeductStockOnCompletion;
use App\Listeners\Pos\QueuePrintJobs;
use App\Listeners\RecordAuthEvents;
use App\Listeners\RecordSentEmail;
use App\Models\Branch;
use App\Models\PersonalAccessToken;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\TenantDatabaseChannel;
use App\Observers\BranchObserver;
use App\Observers\ReservationObserver;
use App\Observers\SubscriptionObserver;
use App\Support\Ai\TenantAi;
use App\Support\Assistant\Llm\LlmProvider;
use App\Support\Assistant\Tools\ToolRegistry;
use App\Support\Branches\CurrentBranch;
use App\Support\Branches\LocalTime;
use App\Support\Dns\DnsResolver;
use App\Support\Dns\NativeDnsResolver;
use App\Support\Modules\ModulePermissions;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\TenantModules;
use App\Support\Platform\PermissionRegistry;
use App\Support\Platform\PlatformAccess;
use App\Support\Settings\PlatformRuntime;
use App\Support\Tenancy\TenantPlan;
use App\Support\Website\Catalog;
use App\Support\Website\ThemeRegistry;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\TimePicker;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DnsResolver::class, NativeDnsResolver::class);
        // Restaurant timezone per tenant, remembered for one request or queued job only.
        $this->app->scoped(LocalTime::class);
        $this->app->singleton(ModuleRegistry::class, fn (): ModuleRegistry => new ModuleRegistry(array_values((array) config('modules.paths'))));
        // Per request, so a long-running worker never keeps one restaurant's answers.
        $this->app->scoped(TenantModules::class);
        $this->app->scoped(TenantPlan::class);
        // AI assistant: resolve the provider for the current tenant (bring-your-own-key via TenantAi).
        // Scoped, so a worker handling many restaurants never reuses one tenant's key.
        $this->app->scoped(TenantAi::class);
        $this->app->scoped(LlmProvider::class, fn (): LlmProvider => app(TenantAi::class)->provider());
        $this->app->bind(ToolRegistry::class, fn (): ToolRegistry => new ToolRegistry);
        $this->app->scoped(PlatformAccess::class);
        $this->app->singleton(PermissionRegistry::class);
        $this->app->scoped(CurrentBranch::class);
        $this->app->singleton(ThemeRegistry::class);
        $this->app->scoped(Catalog::class);
        $this->app->bind(DatabaseChannel::class, TenantDatabaseChannel::class);
    }

    public function boot(): void
    {
        // Required PHP extensions. Without fileinfo, the media library detects every upload as
        // application/octet-stream, so image uploads (Website → Sections, logos, menu photos) are rejected
        // and the owner just sees "no image saved". Warn loudly in local instead of failing silently.
        foreach (['fileinfo', 'gd'] as $extension) {
            if (! extension_loaded($extension) && (app()->environment('local') || app()->runningInConsole())) {
                $message = "PHP extension \"{$extension}\" is not enabled — image uploads will fail. Enable it in php.ini (extension={$extension}) and restart PHP. See docs/SETUP-LOCAL.md.";
                Log::warning($message);
                if (app()->runningInConsole()) {
                    fwrite(STDERR, "\n[dinein] WARNING: {$message}\n");
                }
            }
        }
        // Time-only fields (opening hours, business day end, booking windows) are wall-clock times: never convert them between timezones.
        TimePicker::configureUsing(fn (TimePicker $picker) => $picker->timezone('UTC'));
        // Website themes: each folder under resources/themes becomes a view namespace theme-{key}.
        $this->app->make(ThemeRegistry::class)->all();
        Event::subscribe(RecordAuthEvents::class);
        Event::listen(MessageSent::class, RecordSentEmail::class);
        // New modules bring new permissions: create the missing ones and their default role grants after
        // every migrate, so an upgraded or restored database never denies a page its role should open.
        Event::listen(MigrationsEnded::class, function (): void {
            if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
                app(ModulePermissions::class)->addMissing();
            }
        });
        Branch::observe(BranchObserver::class);
        Reservation::observe(ReservationObserver::class);
        PlanLimits::register();
        PlatformRuntime::apply();
        Event::listen([OrderCompleted::class, OrderRefunded::class], DeductStockOnCompletion::class);
        Event::listen(OrderCompleted::class, RewardCompletedOrders::class);
        Event::listen(OrderRefunded::class, \App\Listeners\Growth\ReverseLoyaltyOnRefund::class);
        Event::listen(OrderStatusChanged::class, PushDeliveryStatus::class);
        Event::listen(OrderStatusChanged::class, DispatchUberDirect::class);
        Event::listen([OrderPlaced::class, PaymentCaptured::class], QueuePrintJobs::class);
        Date::use(CarbonImmutable::class);

        $strict = ! $this->app->isProduction();

        Model::preventLazyLoading($strict);
        Model::preventSilentlyDiscardingAttributes($strict);
        Model::preventAccessingMissingAttributes($strict);

        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Livewire posts to one shared address. These run again there, as they did for the page.
        Livewire::addPersistentMiddleware([
            InitializeTenancyByHost::class, EnsureTenantIsLive::class, EnsureCentralContext::class, ScopeSessionToHost::class,
            HandleImpersonation::class, EnsureAccountIsActive::class, EnsurePanelUserIsVerified::class, EnsureTwoFactorEnrolled::class,
            InitializePanelTenancy::class, EnsureCustomerSessionIsCurrent::class, EnsureStyleguideAccess::class, EnsureModuleEnabled::class,
        ]);

        TrustProxies::at((array) config('dinein.trusted_proxies'));

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Password::defaults(fn (): Password => $this->app->isProduction()
            ? Password::min(12)->letters()->numbers()->uncompromised()
            : Password::min(12)->letters()->numbers());

        // Platform abilities only. Inside a restaurant, an admin must impersonate and be logged.
        Gate::define('platform.admin', fn (User $user): bool => tenant() === null && $user->isSuperAdmin());

        // Platform permissions (platform.{module}.{ability}): Super admin, per-user deny/allow, then roles. See PlatformAccess.
        Gate::before(fn ($user, string $ability): ?bool => $user instanceof User && $ability !== 'platform.admin' && str_starts_with($ability, PermissionRegistry::PREFIX)
            ? app(PlatformAccess::class)->allows($user, $ability)
            : null);

        // New permissions exist as soon as the code that needs them is deployed.
        Event::listen(MigrationsEnded::class, fn () => rescue(fn () => Artisan::call('permissions:sync'), report: false));

        Subscription::observe(SubscriptionObserver::class);
    }
}
