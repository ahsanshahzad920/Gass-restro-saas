<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Models\Register;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;

/**
 * The second screen facing the guest: what is being rung up and the total, refreshed
 * from the till every 2 seconds while the tab is visible. Open it from the POS ("Customer display") and drag the window to the guest screen.
 */
class CustomerDisplay extends Page
{
    protected static string $layout = 'filament-panels::components.layout.base';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'pos/customer-display';

    protected string $view = 'filament.restaurant.customer-display';

    #[Url]
    public ?int $register = null;

    public function getTitle(): string
    {
        return __('Customer display');
    }

    public static function canAccess(): bool
    {
        return Pos::canAccess();
    }

    public function mount(): void
    {
        $this->register ??= Register::query()->where('is_active', true)->orderBy('id')->value('id');
    }

    /** @return array<string, mixed> */
    public function screen(): array
    {
        return (array) Cache::get('pos-display.'.tenant()?->getTenantKey().'.'.$this->register, []);
    }
}
