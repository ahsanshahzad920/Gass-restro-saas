<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\Resources\ProductResource;
use App\Filament\Restaurant\Resources\StaffResource;
use App\Models\Membership;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Support\Tenancy\TenantPlan;
use BackedEnum;
use Filament\Pages\Page;
use Throwable;
use UnitEnum;

/**
 * The onboarding checklist after /signup. Each step is ticked from real data, never by hand.
 * When every required step is done the restaurant is marked onboarded and the page leaves the menu.
 */
class GettingStarted extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-list-checks';

    protected static string|UnitEnum|null $navigationGroup = 'Today';

    protected static ?int $navigationSort = -1;

    protected static ?string $slug = 'getting-started';

    protected string $view = 'filament.restaurant.getting-started';

    public static function getNavigationLabel(): string
    {
        return __('Getting started');
    }

    public function getTitle(): string
    {
        return __('Getting started');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.edit') ?? false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        $tenant = tenant();

        return static::canAccess() && $tenant instanceof Tenant && $tenant->onboarded_at === null;
    }

    /** @return list<array{label: string, text: string, done: bool, url: string|null, optional?: bool}> */
    public function steps(): array
    {
        /** @var Tenant $tenant */
        $tenant = tenant();
        $site = TenantSite::query()->first();
        $url = fn (callable $make): ?string => rescue($make, null, false);
        $plan = app(TenantPlan::class)->current($tenant);
        $sub = Subscription::query()->whereIn('status', ['trialing', 'active', 'past_due'])->latest('id')->first();
        $paysOnline = ! ($sub !== null && ($sub->plan?->type === 'complimentary' || $sub->gateway->value === 'offline' && $sub->status->value === 'active'));

        $steps = array_values(array_filter([
            ['label' => __('Add your menu'), 'text' => __('Add at least five dishes with prices. Photos help them sell.'), 'done' => MenuItem::query()->count() >= 5,
                'url' => $url(fn () => ProductResource::getUrl())],
            ['label' => __('Choose your website look'), 'text' => __('Pick a theme, your colours and upload your logo.'), 'done' => $site?->getFirstMedia('logo') !== null,
                'url' => $url(fn () => WebsiteAppearance::getUrl())],
            ['label' => __('Check your restaurant details'), 'text' => __('Address, phone, opening hours and tax settings.'), 'done' => $tenant->onboarding_step > 1 || $site?->updated_at?->gt($site->created_at) === true,
                'url' => $url(fn () => Settings::getUrl())],
            // Complimentary or manually billed plans have nothing to pay online: no payment step.
            $paysOnline ? ['label' => __('Choose how to pay for your plan'), 'text' => __('Your trial keeps going; the first payment is taken when it ends.'), 'done' => $plan !== null && Subscription::query()->whereNotNull('gateway_subscription_id')->whereIn('status', ['trialing', 'active'])->exists(),
                'url' => $url(fn () => Billing::getUrl())] : null,
            ['label' => __('Invite your team'), 'text' => __('Give managers, cashiers and the kitchen their own sign-in.'), 'done' => Membership::query()->count() > 1, 'optional' => true,
                'url' => $url(fn () => StaffResource::getUrl())],
            ['label' => __('Take your first order'), 'text' => __('Open your website and place a test order.'), 'done' => Order::query()->exists(),
                'url' => $tenant->url()],
            ['label' => __('Connect your own domain'), 'text' => __('Optional. Your site already works on :host.', ['host' => $tenant->slug.'.'.config('dinein.central_domain')]), 'done' => $tenant->domains()->where('type', '!=', 'subdomain')->exists(), 'optional' => true,
                'url' => $url(fn () => route('panel.domains', $tenant->slug))],
        ]));

        if ($tenant->onboarded_at === null && collect($steps)->every(fn (array $s): bool => $s['done'] || ($s['optional'] ?? false))) {
            try {
                $tenant->forceFill(['onboarded_at' => now()])->save();
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $steps;
    }
}
