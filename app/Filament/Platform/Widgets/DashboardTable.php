<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Billing\Metrics;
use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Filament\Platform\Pages\Dashboard;
use Filament\Actions\Action;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;

/** A short dashboard list with a "View all" link to the filtered full list. */
abstract class DashboardTable extends TableWidget
{
    use HasPlatformPermission, InteractsWithPageFilters;

    protected int|string|array $columnSpan = ['md' => 1, 'xl' => 1];

    abstract protected function heading(): string;

    abstract protected function viewAllUrl(): string;

    abstract protected function build(Table $table): Table;

    protected function metrics(): Metrics
    {
        return Dashboard::resolve($this->pageFilters)['metrics'];
    }

    public function table(Table $table): Table
    {
        return $this->build($table)->heading($this->heading())->paginated(false)
            ->headerActions([Action::make('all')->label(__('View all'))->link()->url($this->viewAllUrl())])
            ->emptyStateHeading(__('Nothing here'))->emptyStateIcon('lucide-check');
    }
}
