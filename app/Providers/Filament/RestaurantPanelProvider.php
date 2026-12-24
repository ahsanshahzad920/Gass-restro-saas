<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Enums\TenantRole;
use App\Filament\DineInTheme;
use App\Filament\Restaurant\Pages\Hub;
use App\Filament\Restaurant\Pages\Kds;
use App\Filament\Restaurant\Pages\MyNotifications;
use App\Filament\Restaurant\Pages\Pos;
use App\Filament\Restaurant\RestaurantResource;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCentralContext;
use App\Http\Middleware\EnsurePanelUserIsVerified;
use App\Http\Middleware\EnsureTwoFactorEnrolled;
use App\Http\Middleware\HandleImpersonation;
use App\Http\Middleware\InitializeFilamentTenancy;
use App\Http\Middleware\MaintenanceWindows;
use App\Http\Middleware\RestaurantTimezone;
use App\Http\Middleware\ScopeSessionToHost;
use App\Http\Middleware\SetPanelLocale;
use App\Models\Tenant;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * The restaurant back office: /manage/{restaurant}/...
 * CRUD, settings and admin screens live here. POS, KDS and the order board are our own Livewire pages.
 */
class RestaurantPanelProvider extends PanelProvider
{
    public function register(): void
    {
        parent::register();

        // Post-login, land staff on their role's home (see home()) instead of the panel root.
        $this->app->bind(
            \Filament\Auth\Http\Responses\Contracts\LoginResponse::class,
            \App\Http\Responses\RestaurantLoginResponse::class,
        );
    }

    public function boot(): void
    {
        // An icon-only filter button with a count badge has a name that does not match what is seen (WCAG 2.5.3).
        Table::configureUsing(fn (Table $table) => $table->filtersTriggerAction(fn (Action $action) => $action->button()->label(__('Filter'))));
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('restaurant')
            ->domain((string) config('dinein.central_domain'))
            ->path('manage')
            ->tenant(Tenant::class, slugAttribute: 'slug')
            ->tenantMenu(fn (): bool => (auth()->user()?->getTenants($panel)->count() ?? 0) > 1)
            ->discoverResources(in: app_path('Filament/Restaurant/Resources'), for: 'App\\Filament\\Restaurant\\Resources')
            ->discoverPages(in: app_path('Filament/Restaurant/Pages'), for: 'App\\Filament\\Restaurant\\Pages')
            ->navigationGroups([
                // Resources name their group in English; the label shown is translated.
                // Ordered by daily use; everything after the first two starts collapsed (Filament remembers it per browser).
                ...array_map(fn (string $group, int $i): NavigationGroup => NavigationGroup::make($group)->label(fn (): string => __($group))->collapsed($i >= 2), $groups = [
                    'Today', 'Menu', 'Customers & Marketing', 'Inventory', 'Finance', 'Floor', 'Website', 'Team & Settings',
                ], array_keys($groups)),
            ])
            ->navigationItems([
                // Opens the public restaurant website in a new tab when the Website module is on.
                NavigationItem::make('viewWebsite')->label(fn (): string => __('View website'))->icon('lucide-external-link')
                    ->group('Website')->sort(0)->openUrlInNewTab()
                    ->url(fn (): string => ($t = Filament::getTenant()) instanceof Tenant ? $t->url() : '#')
                    ->visible(fn (): bool => RestaurantResource::moduleOn('website')),
            ])
            ->homeUrl(fn (): ?string => self::home())
            ->databaseNotifications()
            ->userMenuItems([
                Action::make('myNotifications')->label(fn (): string => __('My notifications'))->icon('lucide-bell')
                    ->url(fn (): string => MyNotifications::getUrl()),
            ])
            ->databaseNotificationsPolling('30s')
            // Platform announcements for this restaurant's plan (Platform > Announcements).
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): string => view('filament.restaurant.announcements')->render())
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => view('filament.restaurant.impersonation-banner')->render())
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): string => view('filament.restaurant.sidebar-upgrade')->render())
            // Gracefully handle a background poll that fails after the session/impersonation ends,
            // instead of Livewire's full-screen error <dialog>.
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.restaurant.session-guard')->render())
            ->plugin(DineInTheme::make())
            // Rail (76px) + module panel (240px) = 316px open; rail only when collapsed.
            ->sidebarWidth('19.75rem')
            ->collapsedSidebarWidth('4.75rem')
            ->middleware(['web', EnsureCentralContext::class, ScopeSessionToHost::class, HandleImpersonation::class, AuthenticateSession::class], isPersistent: true)
            ->authGuard('web')
            ->authMiddleware([Authenticate::class, EnsureAccountIsActive::class, EnsurePanelUserIsVerified::class], isPersistent: true)
            ->tenantMiddleware([MaintenanceWindows::class.':tenant', InitializeFilamentTenancy::class, RestaurantTimezone::class, SetPanelLocale::class, EnsureTwoFactorEnrolled::class], isPersistent: true);
    }

    /** Where each person lands in the back office: kitchen staff on the KDS, cashiers on the POS, everyone else on the Hub. */
    public static function home(): ?string
    {
        $user = auth()->user();

        return match (true) {
            $user?->hasRole(TenantRole::Kitchen->value) === true && Kds::canAccess() => Kds::getUrl(),
            ($user?->hasRole(TenantRole::Cashier->value) || $user?->hasRole(TenantRole::Waiter->value)) && Pos::canAccess() => Pos::getUrl(),
            Hub::canAccess() => Hub::getUrl(),
            Pos::canAccess() => Pos::getUrl(),
            Kds::canAccess() => Kds::getUrl(),
            default => null,
        };
    }
}
