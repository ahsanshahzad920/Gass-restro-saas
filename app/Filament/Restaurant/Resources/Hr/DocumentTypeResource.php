<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\DocumentTypeResource\ManageDocumentTypes;
use App\Models\Hr\DocumentType;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DocumentTypeResource extends HrResource
{
    protected static ?string $model = DocumentType::class;

    protected static string $permission = 'hrms.org';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage', 'view' => 'manage', 'create' => 'manage', 'update' => 'manage', 'delete' => 'manage', 'restore' => 'manage', 'export' => 'manage'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-file-text';

    protected static ?int $navigationSort = 22;

    public static function getModelLabel(): string
    {
        return __('document type');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Document types');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96)->placeholder(__('Passport, visa, contract…')),
            Toggle::make('requires_expiry')->label(__('Has an expiry date'))->default(false),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                IconColumn::make('requires_expiry')->label(__('Expiry'))->boolean(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDocumentTypes::route('/')];
    }
}
