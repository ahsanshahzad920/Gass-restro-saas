<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\Hr\SalaryProfileResource\ManageSalaryProfiles;
use App\Models\Hr\SalaryProfile;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SalaryProfileResource extends HrResource
{
    protected static ?string $model = SalaryProfile::class;

    protected static string $permission = 'hrms.payroll';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage_setup', 'view' => 'manage_setup', 'create' => 'manage_setup', 'update' => 'manage_setup', 'delete' => 'manage_setup', 'restore' => 'manage_setup', 'export' => 'manage_setup'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-banknote';

    protected static ?int $navigationSort = 52;

    public static function getModelLabel(): string
    {
        return __('salary profile');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Salary profiles');
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = static::visibleBranchIds();

        return $ids === null ? parent::getEloquentQuery()
            : parent::getEloquentQuery()->whereHas('employee', fn (Builder $q) => $q->whereIn('branch_id', $ids));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('employee_id')->label(__('Employee'))->native()->searchable()->required()
                ->relationship('employee', 'name', fn (Builder $query) => static::scopeToBranches($query)),
            Select::make('salary_structure_id')->label(__('Structure'))->native()->relationship('structure', 'name'),
            Select::make('pay_type')->label(__('Pay type'))->native()->required()->default('monthly')
                ->options(['monthly' => __('Monthly salary'), 'hourly' => __('Hourly')]),
            Money::field('base_salary_minor', 'Base (monthly salary or hourly rate)')->required()
                ->dehydrateStateUsing(fn ($state): int => $state === null || $state === '' ? 0 : Money::toMinor($state)),
            DatePicker::make('effective_from')->label(__('Effective from'))->native(false)->required()->default(now()),
            DatePicker::make('effective_to')->label(__('Effective to'))->native(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee', 'structure']))
            ->defaultSort('effective_from', 'desc')
            ->columns([
                TextColumn::make('employee.name')->label(__('Employee'))->searchable(),
                TextColumn::make('pay_type')->label(__('Type'))->badge(),
                Money::column('base_salary_minor', 'Base'),
                TextColumn::make('structure.name')->label(__('Structure'))->placeholder('—'),
                TextColumn::make('effective_from')->label(__('From'))->date(),
                TextColumn::make('effective_to')->label(__('To'))->date()->placeholder(__('Current')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSalaryProfiles::route('/')];
    }
}
