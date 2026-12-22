<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\DepartmentResource\ManageDepartments;
use App\Models\Hr\Department;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DepartmentResource extends HrResource
{
    protected static ?string $model = Department::class;

    protected static string $permission = 'hrms.org';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage', 'view' => 'manage', 'create' => 'manage', 'update' => 'manage', 'delete' => 'manage', 'restore' => 'manage', 'export' => 'manage'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-building-2';

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('department');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Departments');
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return static::scopeToBranches(parent::getEloquentQuery());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            \App\Filament\Restaurant\Resources\FloorResource::branchField(),
            Toggle::make('is_active')->label(__('Active'))->default(true),
            Textarea::make('description')->label(__('Description'))->maxLength(255)->columnSpanFull(),
            \Filament\Forms\Components\TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('branch'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDepartments::route('/')];
    }
}
