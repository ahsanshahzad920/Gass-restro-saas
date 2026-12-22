<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\Hr\PayslipResource\ManagePayslips;
use App\Models\Hr\Payslip;
use BackedEnum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PayslipResource extends HrResource
{
    protected static ?string $model = Payslip::class;

    protected static string $permission = 'hrms.payroll';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'view', 'view' => 'view'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-file-text';

    protected static ?int $navigationSort = 57;

    public static function getModelLabel(): string
    {
        return __('payslip');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Payslips');
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = static::visibleBranchIds();

        return $ids === null ? parent::getEloquentQuery()
            : parent::getEloquentQuery()->whereHas('employee', fn (Builder $q) => $q->whereIn('branch_id', $ids));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee', 'run.period']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('run.period.name')->label(__('Period'))->searchable(),
                TextColumn::make('employee.name')->label(__('Employee'))->searchable(),
                Money::column('gross_minor', 'Gross'),
                Money::column('tax_minor', 'Tax'),
                Money::column('ss_employee_minor', 'Social security'),
                Money::column('net_minor', 'Net'),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->color(fn (string $state): string => match ($state) {'paid' => 'success', 'approved' => 'info', default => 'gray'}),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()
                    ->options(['draft' => __('Draft'), 'calculated' => __('Calculated'), 'approved' => __('Approved'), 'paid' => __('Paid')]),
            ], layout: FiltersLayout::AboveContent);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayslips::route('/')];
    }
}
