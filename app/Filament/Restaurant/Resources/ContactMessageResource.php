<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\ContactMessageResource\ManageContactMessages;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\ContactMessage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Messages sent from the website contact form. Opening one marks it read. */
class ContactMessageResource extends RestaurantResource
{
    protected static ?string $model = ContactMessage::class;

    protected static string $permission = 'website';

    protected static ?string $module = 'website';

    protected static ?string $slug = 'website/messages';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-inbox';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('message');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Contact messages');
    }

    public static function canViewAny(): bool
    {
        return static::moduleOn('website') && (auth()->user()?->can('website.messages') ?? false);
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function getNavigationBadge(): ?string
    {
        $unread = ContactMessage::query()->whereNull('read_at')->count();

        return $unread > 0 ? (string) $unread : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('name')->label(__('Name')),
            TextEntry::make('email')->label(__('Email'))->copyable(),
            TextEntry::make('phone')->label(__('Phone'))->placeholder('—'),
            TextEntry::make('created_at')->label(__('Received'))->dateTime(),
            TextEntry::make('subject')->label(__('Subject'))->placeholder('—')->columnSpanFull(),
            TextEntry::make('message')->label(__('Message'))->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->weight(fn (ContactMessage $r): ?string => $r->read_at === null ? 'bold' : null),
                TextColumn::make('email')->label(__('Email'))->searchable(),
                TextColumn::make('subject')->label(__('Subject'))->placeholder('—')->limit(50),
                TextColumn::make('created_at')->label(__('Received'))->since()->sortable(),
            ])
            ->filters([TernaryFilter::make('read_at')->label(__('Read'))->nullable()])
            ->recordActions([
                ViewAction::make()->after(fn (ContactMessage $record) => $record->read_at ?? $record->forceFill(['read_at' => now()])->save()),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageContactMessages::route('/')];
    }
}
