<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\FloorResource;
use App\Filament\Restaurant\Resources\Hr\DesignationResource\ManageDesignations;
use App\Models\Hr\Designation;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DesignationResource extends HrResource
{
    protected static ?string $model = Designation::class;

    protected static string $permission = 'hrms.org';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage', 'view' => 'manage', 'create' => 'manage', 'update' => 'manage', 'delete' => 'manage', 'restore' => 'manage', 'export' => 'manage'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-id-card';

    protected static ?int $navigationSort = 21;

    public static function getModelLabel(): string
    {
        return __('designation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Designations');
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopeToBranches(parent::getEloquentQuery());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            FloorResource::branchField()->live(),
            Select::make('department_id')->label(__('Department'))->native()
                ->relationship('department', 'name', fn (Builder $query, Get $get) => $query->where('branch_id', $get('branch_id'))),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            TextInput::make('salary_grade')->label(__('Salary grade'))->maxLength(48)->placeholder(__('e.g. G3')),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'department']))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('department.name')->label(__('Department'))->placeholder('—'),
                TextColumn::make('salary_grade')->label(__('Grade'))->placeholder('—'),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDesignations::route('/')];
    }
}
