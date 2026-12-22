<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\FloorResource;
use App\Filament\Restaurant\Resources\Hr\ShiftResource\ManageShifts;
use App\Models\Hr\Shift;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ShiftResource extends HrResource
{
    protected static ?string $model = Shift::class;

    protected static string $permission = 'hrms.shifts';

    /** @var array<string, string> viewAny/view use "view"; create/update/delete use "manage". */
    protected static array $abilities = ['viewAny' => 'view', 'view' => 'view', 'create' => 'manage', 'update' => 'manage', 'delete' => 'manage', 'restore' => 'manage', 'export' => 'manage'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-clock';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('shift');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Shifts');
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopeToBranches(parent::getEloquentQuery());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            FloorResource::branchField(),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96)->placeholder(__('Morning, Evening…')),
            TimePicker::make('start_time')->label(__('Starts'))->seconds(false)->required(),
            TimePicker::make('end_time')->label(__('Ends'))->seconds(false)->required()->helperText(__('An end before the start means an overnight shift.')),
            TextInput::make('break_minutes')->label(__('Unpaid break (minutes)'))->integer()->minValue(0)->default(0),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('branch'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('start_time')->label(__('Starts'))->formatStateUsing(fn ($state): string => substr((string) $state, 0, 5)),
                TextColumn::make('end_time')->label(__('Ends'))->formatStateUsing(fn ($state): string => substr((string) $state, 0, 5)),
                TextColumn::make('hours')->label(__('Paid hours'))->state(fn (Shift $r): string => number_format($r->minutes() / 60, 2)),
                IconColumn::make('is_overnight')->label(__('Overnight'))->boolean(),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageShifts::route('/')];
    }
}
