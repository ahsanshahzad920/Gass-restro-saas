<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\FloorResource;
use App\Filament\Restaurant\Resources\Hr\GeofenceResource\ManageGeofences;
use App\Models\Hr\Geofence;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class GeofenceResource extends HrResource
{
    protected static ?string $model = Geofence::class;

    protected static string $permission = 'hrms.attendance';

    /** @var array<string, string> Every ability maps to the geofence-management permission. */
    protected static array $abilities = ['viewAny' => 'manage_geofences', 'view' => 'manage_geofences', 'create' => 'manage_geofences', 'update' => 'manage_geofences', 'delete' => 'manage_geofences', 'restore' => 'manage_geofences', 'export' => 'manage_geofences'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-map-pin';

    protected static ?int $navigationSort = 34;

    public static function getModelLabel(): string
    {
        return __('geofence');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Geofences');
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopeToBranches(parent::getEloquentQuery());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            FloorResource::branchField(),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            TextInput::make('latitude')->label(__('Latitude'))->numeric()->required()->minValue(-90)->maxValue(90),
            TextInput::make('longitude')->label(__('Longitude'))->numeric()->required()->minValue(-180)->maxValue(180),
            TextInput::make('radius_meters')->label(__('Radius (metres)'))->integer()->minValue(10)->default(100)->required(),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('branch'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                TextColumn::make('radius_meters')->label(__('Radius (m)'))->numeric(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGeofences::route('/')];
    }
}
