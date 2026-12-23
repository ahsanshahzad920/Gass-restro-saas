<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\DineInTheme;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCentralContext;
use App\Http\Middleware\EnsurePanelUserIsVerified;
use App\Http\Middleware\EnsureTwoFactorEnrolled;
use App\Http\Middleware\PlatformSecurity;
use App\Http\Middleware\PlatformTimezone;
use App\Http\Middleware\RedirectNonPlatformUsers;
use App\Http\Middleware\ScopeSessionToHost;
use App\Models\Activity;
use App\Support\Audit\AuditScope;
use App\Support\UserTime;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * The platform back office at {central}/admin for Dine In staff: restaurants, plans, subscriptions,
 * payments, coupons, gateways, the landing page, announcements, settings, admins, audit and health.
 * Every person here has a platform role and two-factor authentication.
 */
class PlatformPanelProvider extends PanelProvider
{
    /** Never written to the audit log. */
    private const array SECRET = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'credentials', 'updated_at', 'created_at'];

    /** Every create, update and delete made from the Platform panel is written to the audit log. */
    public function boot(): void
    {
        $platform = fn (): bool => Filament::getCurrentPanel()?->getId() === 'platform';
        Table::configureUsing(function (Table $table) use ($platform): void {
            if ($platform()) {
                $table->emptyStateDescription(__('Nothing here yet. Add the first one with the button at the top, or clear the filters.'));
            }
        });
        // Translatable fields (spatie) reach edit forms as all translations; give the form the current-locale text.
        EditAction::configureUsing(function (EditAction $action) use ($platform): void {
            if ($platform()) {
                $action->mutateRecordDataUsing(function (array $data, Model $record): array {
                    if (property_exists($record, 'translatable') && method_exists($record, 'getTranslation')) {
                        foreach ((array) $record->translatable as $field) {
                            $data[$field] = $record->getTranslation($field, app()->getLocale(), true);
                        }
                    }

                    return $data;
                });
            }
        });
        // One audit scope per action: action-specific entries replace the generic "updated" duplicates.
        Action::configureUsing(function (Action $action) use ($platform): void {
            if ($platform()) {
                $action->before(fn () => AuditScope::start())->after(fn () => AuditScope::end());
            }
        });
        DeleteAction::configureUsing(function (DeleteAction $action) use ($platform): void {
            if ($platform()) {
                $action->modalDescription(__('This deletes it permanently. It cannot be undone.'));
            }
        });
        DeleteBulkAction::configureUsing(function (DeleteBulkAction $action) use ($platform): void {
            if ($platform()) {
                $action->modalDescription(__('This deletes the selected rows permanently. It cannot be undone.'));
            }
        });
        Event::listen(['eloquent.created: *', 'eloquent.updated: *', 'eloquent.deleted: *'], function (string $event, array $payload): void {
            $model = $payload[0] ?? null;
            if (! $model instanceof Model || $model instanceof Activity || Filament::getCurrentPanel()?->getId() !== 'platform' || ! auth()->check()) {
                return;
            }

            $verb = Str::between($event, 'eloquent.', ':');
            activity('platform')->causedBy(auth()->user())->performedOn($model)->event(Str::snake(class_basename($model)).'.'.$verb)
                ->withProperties($verb === 'updated'
                    ? ['changes' => collect(Arr::except($model->getChanges(), self::SECRET))->mapWithKeys(fn ($v, string $k): array => [$k => ['before' => $model->getOriginal($k), 'after' => $v]])->all()]
                        + (array_intersect(array_keys($model->getChanges()), self::SECRET) !== [] ? ['secrets_changed' => array_values(array_intersect(array_keys($model->getChanges()), self::SECRET))] : [])
                    : ['attributes' => Arr::except($model->getAttributes(), self::SECRET)])
                ->log(ucfirst($verb).' '.Str::lower(Str::headline(class_basename($model))));
        });
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('platform')
            ->domain((string) config('dinein.central_domain'))
            ->path('admin')
            ->brandName(fn (): string => config('app.name').' · '.__('Platform'))
            ->discoverResources(in: app_path('Filament/Platform/Resources'), for: 'App\\Filament\\Platform\\Resources')
            ->discoverPages(in: app_path('Filament/Platform/Pages'), for: 'App\\Filament\\Platform\\Pages')
            ->discoverWidgets(in: app_path('Filament/Platform/Widgets'), for: 'App\\Filament\\Platform\\Widgets')
            ->navigationGroups(array_map(fn (string $group): NavigationGroup => NavigationGroup::make($group)->label(fn (): string => __($group)), [
                'Restaurants', 'Billing', 'Website', 'Communication', 'Reports', 'Users & Access', 'System',
            ]))
            // Database backups now live in-panel as the Backups page (System group); two-factor resets
            // are an action on the in-panel Users list (Users & Access). The legacy /admin/tools screens
            // (sidebar-less) are no longer linked.
            ->navigationItems([
                NavigationItem::make(fn (): string => __('Two-factor resets'))->group('System')->icon('lucide-key-round')->sort(60)
                    ->url(fn (): string => \App\Filament\Platform\Resources\UserResource::getUrl('index'))
                    ->visible(fn (): bool => auth()->user()?->canPlatform('users.manage') ?? false),
            ])
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => view('filament.platform.impersonation-banner')->render())
            // System status lives as a compact dot in the topbar (keeps the sidebar rail foot clear).
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn (): string => auth()->check() ? view('filament.platform.topbar-status')->render() : '')
            // First sign-in: default the display timezone from the browser (once).
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => UserTime::needsBrowserDefault()
                ? '<script>fetch('.json_encode(route('account.browser-timezone')).', {method: "POST", headers: {"Content-Type": "application/json", "X-CSRF-TOKEN": '.json_encode(csrf_token()).', "Accept": "application/json"}, body: JSON.stringify({tz: Intl.DateTimeFormat().resolvedOptions().timeZone})}).then(r => r.json()).then(d => d.changed && location.reload()).catch(() => {});</script>'
                : '')
            ->homeUrl(fn (): string => auth()->user()?->canPlatform('dashboard.access') ? url('admin') : url('admin/my-account'))
            ->databaseNotifications()
            ->globalSearch()
            ->globalSearchKeyBindings(['mod+k'])
            ->globalSearchFieldKeyBindingSuffix()
            ->plugin(DineInTheme::make())
            // After the theme: match the restaurant rail (76px) + module panel (240px) = 316px.
            ->sidebarWidth('19.75rem')
            ->collapsedSidebarWidth('4.75rem')
            ->middleware(['web', EnsureCentralContext::class, ScopeSessionToHost::class, AuthenticateSession::class, RedirectNonPlatformUsers::class, PlatformSecurity::class], isPersistent: true)
            ->authGuard('web')
            ->authMiddleware([Authenticate::class, EnsureAccountIsActive::class, EnsurePanelUserIsVerified::class, EnsureTwoFactorEnrolled::class, PlatformTimezone::class], isPersistent: true);
    }
}
