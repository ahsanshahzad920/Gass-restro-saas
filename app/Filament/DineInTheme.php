<?php

declare(strict_types=1);

namespace App\Filament;

use App\Support\Design\DesignTokens;
use App\Support\Design\FilamentPalette;
use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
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
    /** @var Closure(): (array{percent: int, value: string, label: string}|null) */
    private Closure $gauge;

    /** @var Closure(): array<string, list<array{string, string, string, string}>> */
    private Closure $palette;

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
            ->font('Figtree Variable', provider: BundledFont::class)
            ->colors(FilamentPalette::from(DesignTokens::load()))
            ->brandName((string) config('app.name'))
            ->brandLogo(fn (): HtmlString => new HtmlString(Blade::render('<x-brand />')))
            ->favicon(asset('brand/icon.svg'))
            ->sidebarWidth('17.5rem')
            ->globalSearch(false)
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): HtmlString => new HtmlString(Blade::render("@vite('resources/js/dashboard.js')")))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): string => view('filament.sidebar-top', ['gauge' => ($this->gauge)()])->render())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.palette', ['groups' => ($this->palette)()])->render());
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
