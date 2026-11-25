<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Models\Subscription;
use App\Models\User;
use App\Observers\SubscriptionObserver;
use App\Support\Dns\DnsResolver;
use App\Support\Dns\NativeDnsResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DnsResolver::class, NativeDnsResolver::class);
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);

        $strict = ! $this->app->isProduction();

        Model::preventLazyLoading($strict);
        Model::preventSilentlyDiscardingAttributes($strict);
        Model::preventAccessingMissingAttributes($strict);

        DB::prohibitDestructiveCommands($this->app->isProduction());

        TrustProxies::at((array) config('dinein.trusted_proxies'));

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Password::defaults(fn (): Password => $this->app->isProduction()
            ? Password::min(12)->letters()->numbers()->uncompromised()
            : Password::min(12)->letters()->numbers());

        // Platform abilities only. Inside a restaurant, an admin must impersonate and be logged.
        Gate::define('platform.admin', fn (User $user): bool => tenant() === null && $user->isSuperAdmin());

        Subscription::observe(SubscriptionObserver::class);
    }
}
