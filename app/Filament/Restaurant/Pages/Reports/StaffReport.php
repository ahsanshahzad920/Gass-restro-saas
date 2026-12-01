<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportPage;
use App\Models\User;

class StaffReport extends ReportPage
{
    protected static ?string $slug = 'reports/staff-report';

    protected static ?int $navigationSort = 6;

    public static function title(): string
    {
        return __('Staff');
    }

    public function columns(): array
    {
        return ['name' => [__('Staff'), 'text'], 'orders' => [__('Orders'), 'number'], 'sales' => [__('Sales'), 'money'], 'average' => [__('Average ticket'), 'money']];
    }

    public function rows(): array
    {
        $names = User::query()->pluck('name', 'id');

        return $this->orders()->selectRaw('created_by_id, count(*) as orders, sum(total_minor) as sales')->groupBy('created_by_id')->orderByDesc('sales')->toBase()->get()
            ->map(fn ($r) => ['name' => $r->created_by_id ? ($names[$r->created_by_id] ?? '?') : __('Online and delivery apps'), 'orders' => (int) $r->orders, 'sales' => (int) $r->sales, 'average' => $r->orders ? intdiv((int) $r->sales, (int) $r->orders) : 0])->all();
    }
}
