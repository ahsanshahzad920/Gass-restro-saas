<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\HolidayResource\ManageHolidays;
use App\Models\Hr\Holiday;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class HolidayResource extends HrResource
{
    protected static ?string $model = Holiday::class;

    protected static string $permission = 'hrms.org';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage', 'view' => 'manage', 'create' => 'manage', 'update' => 'manage', 'delete' => 'manage', 'restore' => 'manage', 'export' => 'manage'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-calendar-days';

    protected static ?int $navigationSort = 23;

    public static function getModelLabel(): string
    {
        return __('holiday');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Holidays');
    }

    public static function getEloquentQuery(): Builder
    {
        // Holidays may be branch-specific or for all branches (null); show both to a branch-scoped user.
        $ids = static::visibleBranchIds();

        return $ids === null ? parent::getEloquentQuery()
            : parent::getEloquentQuery()->where(fn (Builder $q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $ids));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            DatePicker::make('date')->label(__('Date'))->required()->native(false),
            Select::make('branch_id')->label(__('Branch'))->native()
                ->relationship('branch', 'name', fn (Builder $query) => $query->where('is_active', true))
                ->placeholder(__('All branches')),
            Toggle::make('recurring_yearly')->label(__('Every year'))->default(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date')
            ->modifyQueryUsing(fn ($query) => $query->with('branch'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('date')->label(__('Date'))->date(),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray')->placeholder(__('All branches')),
                IconColumn::make('recurring_yearly')->label(__('Yearly'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageHolidays::route('/')];
    }
}
