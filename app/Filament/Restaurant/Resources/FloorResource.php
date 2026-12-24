<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\FloorResource\ManageFloors;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\Floor;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class FloorResource extends RestaurantResource
{
    protected static ?string $model = Floor::class;

    protected static string $permission = 'floors';

    protected static ?string $module = 'floors';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-layers';

    protected static string|UnitEnum|null $navigationGroup = 'Floor';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('floor');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Floors');
    }

    public static function branchField(): Select
    {
        return Select::make('branch_id')->label(__('Branch'))->relationship('branch', 'name', fn (Builder $query) => $query->where('is_active', true))->required()->native()
            ->default(fn () => Branch::query()->where('is_default', true)->value('id'));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            static::branchField(),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(64)->placeholder(__('Ground floor, Terrace…')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->modifyQueryUsing(fn ($query) => $query->with('branch')->withCount('zones'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                TextColumn::make('zones_count')->label(__('Zones'))->numeric(),
            ])
            ->filters([SelectFilter::make('branch_id')->label(__('Branch'))->relationship('branch', 'name')])
            ->recordActions([
                EditAction::make()->visible(fn (): bool => static::allowed('update')),
                DeleteAction::make()->visible(fn (): bool => static::allowed('delete')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageFloors::route('/')];
    }
}
