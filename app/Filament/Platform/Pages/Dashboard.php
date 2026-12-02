<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    public static function canAccess(): bool
    {
        return auth()->user()?->canPlatform('dashboard') ?? false;
    }

    public function getTitle(): string
    {
        return __('Platform overview');
    }

    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 3];
    }
}
