<?php

declare(strict_types=1);

namespace App\Filament;

use App\Support\Design\DesignTokens;
use App\Support\Design\FilamentPalette;
use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentIcon;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * Makes any Filament panel look like the rest of the product. The owner and admin panels only add
 * their own navigation, gauge and palette entries.
 */
final class DineInTheme implements Plugin
{
    /**
     * "Soft Coral" primary. Filament paints filled buttons and link text with 600, and white on #D4502C is
     * only 4.2:1, so 600 is coral-700 (#B23F21, 5.8:1); #E8603C (500) is the chart/icon accent.
     *
     * @var array<int, string>
     */
    public const array CORAL = [
        50 => '#fff3ef', 100 => '#fde4db', 200 => '#fac7b6', 300 => '#f6a58c', 400 => '#ef8263', 500 => '#e8603c',
        600 => '#b23f21', 700 => '#8e331c', 800 => '#6f2a18', 900 => '#5a2213', 950 => '#3a160c',
    ];

    /** @var Closure(): (array{percent: int, value: string, label: string}|null) */
    private Closure $gauge;

    /** @var Closure(): array<string, list<array{string, string, string, string}>> */
    private Closure $palette;

    /**
     * Warm neutral for Filament's gray (borders, hovers, toggles off, table heads). The old scale came from the green
     * "Tomato & Ink" tokens, which tinted every neutral state grey-green.
     *
     * @var array<int, string>
     */
    public const array WARM_GRAY = [
        50 => '#faf6f4', 100 => '#f4eeeb', 200 => '#eadbd4', 300 => '#d9c9c2', 400 => '#a89890', 500 => '#8a817c',
        600 => '#746b66', 700 => '#4a4340', 800 => '#2e2420', 900 => '#241c19', 950 => '#1a1412',
    ];

    public function __construct()
    {
        $this->gauge = fn (): ?array => null;
        $this->palette = fn (): array => [];
    }

    public static function make(): self
    {
        return new self;
    }

    public function getId(): string
    {
        return 'dinein-theme';
    }

    /** @param Closure(): (array{percent: int, value: string, label: string}|null) $gauge */
    public function gauge(Closure $gauge): self
    {
        $this->gauge = $gauge;

        return $this;
    }

    /** @param Closure(): array<string, list<array{string, string, string, string}>> $palette */
    public function palette(Closure $palette): self
    {
        $this->palette = $palette;

        return $this;
    }

    public function register(Panel $panel): void
    {
        $panel
            ->viteTheme('resources/css/filament/theme.css')
            ->font('Plus Jakarta Sans Variable', provider: BundledFont::class)
            ->colors(['primary' => self::CORAL, 'gray' => self::WARM_GRAY, 'success' => Color::Green, 'danger' => Color::Red, 'warning' => Color::Amber, 'info' => Color::Blue] + FilamentPalette::from(DesignTokens::load()))
            ->brandName((string) config('app.name'))
            ->brandLogo(fn (): HtmlString => new HtmlString(Blade::render('<x-brand />')))
            ->favicon(asset('brand/icon.svg'))
            ->sidebarWidth('15.5rem')
            ->sidebarCollapsibleOnDesktop()
            ->collapsedSidebarWidth('4.5rem')
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): string => view('filament.topbar-user')->render())
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): HtmlString => new HtmlString(Blade::render("@vite('resources/js/dashboard.js')")))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): string => view('filament.sidebar-top', ['gauge' => ($this->gauge)()])->render());

        // The custom nav-only command palette replaces Filament's global search on the restaurant panel.
        // The platform panel keeps Filament's native global search, which searches records (restaurants,
        // users, payments, contact requests…), grouped and permission-aware.
        if ($panel->getId() !== 'platform') {
            $panel
                ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn (): string => view('filament.topbar-search')->render())
                ->globalSearch(false)
                ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.palette', ['groups' => ($this->palette)()])->render());
        }
    }

    public function boot(Panel $panel): void
    {
        FilamentIcon::register([
            'panels::sidebar.collapse-button' => 'lucide-menu',
            'panels::topbar.open-sidebar-button' => 'lucide-menu',
            'panels::topbar.close-sidebar-button' => 'lucide-x',
            'modal.close-button' => 'lucide-x',
            'notifications::notification.close-button' => 'lucide-x',
        ]);
    }
}
