<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\SupplierResource\ManageSuppliers;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Supplier;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use UnitEnum;

class SupplierResource extends RestaurantResource
{
    protected static ?string $model = Supplier::class;

    protected static string $permission = 'suppliers';

    protected static ?string $module = 'inventory';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-truck';

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 70;

    public static function getModelLabel(): string
    {
        return __('supplier');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Suppliers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(120),
            TextInput::make('contact_name')->label(__('Contact'))->maxLength(96),
            TextInput::make('phone')->label(__('Phone'))->tel()->maxLength(32),
            TextInput::make('email')->label(__('Email'))->email(),
            Textarea::make('notes')->label(__('Notes'))->rows(2)->maxLength(500)->columnSpanFull(),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->withCount('purchases'))
            ->columns([
                TextColumn::make('name')->label(__('Supplier'))->searchable()->description(fn (Supplier $s): ?string => $s->contact_name),
                TextColumn::make('phone')->label(__('Phone'))->placeholder('—'),
                TextColumn::make('email')->label(__('Email'))->placeholder('—'),
                TextColumn::make('purchases_count')->label(__('Purchases'))->numeric(),
                ToggleColumn::make('is_active')->label(__('Active'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([EditAction::make(), DeleteAction::make(), RestoreAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuppliers::route('/')];
    }
}
