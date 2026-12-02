<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Concerns\HasPlatformPermission;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    use HasPlatformPermission;

    protected static ?string $permission = 'dashboard.access';

    public function getTitle(): string
    {
        return __('Platform overview');
    }

    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 3];
    }
}
