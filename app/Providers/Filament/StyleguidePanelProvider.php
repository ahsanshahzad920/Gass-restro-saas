<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\DineInTheme;
use App\Filament\Styleguide\Pages\Orders;
use App\Http\Middleware\EnsureCentralContext;
use App\Http\Middleware\EnsureStyleguideAccess;
use App\Http\Middleware\HandleImpersonation;
use App\Http\Middleware\ScopeSessionToHost;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;

/** Shows the theme on real Filament parts. The owner and admin panels arrive in phases 6 and 8. */
class StyleguidePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $item = fn (string $label, string $icon, ?string $badge = null): NavigationItem => NavigationItem::make($label)->icon($icon)->url('#')->badge($badge)->sort(10);

        return $panel
            ->id('styleguide')
            ->domain((string) config('dinein.central_domain'))
            ->path('styleguide/panel')
            ->default()
            ->pages([Orders::class])
            ->homeUrl(fn (): string => Orders::getUrl(panel: 'styleguide'))
            ->navigationItems([
                $item('Kitchen', 'lucide-chef-hat', '4'), $item('Tables', 'lucide-armchair'), $item('Bookings', 'lucide-calendar-clock', '2'),
                $item('Menu', 'lucide-book-open')->group('Restaurant'), $item('Guests', 'lucide-users')->group('Restaurant'),
                $item('Reports', 'lucide-chart-no-axes-column')->group('Restaurant'), $item('Website', 'lucide-panels-top-left')->group('Restaurant'),
            ])
            ->plugin(DineInTheme::make()
                ->gauge(fn (): array => ['percent' => 64, 'value' => '1h 48m', 'label' => 'left in dinner'])
                ->palette(fn (): array => ['Styleguide' => [['Foundations', route('styleguide'), 'book-open', 'tokens colour type'], ['Components', route('styleguide', 'components'), 'book-open', 'buttons forms']]]))
            ->middleware(['web', EnsureCentralContext::class, ScopeSessionToHost::class, HandleImpersonation::class, EnsureStyleguideAccess::class]);
    }
}
