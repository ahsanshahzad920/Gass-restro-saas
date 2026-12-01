<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\WebsitePostCategoryResource\ManageWebsitePostCategories;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\SitePostCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class WebsitePostCategoryResource extends RestaurantResource
{
    protected static ?string $model = SitePostCategory::class;

    protected static string $permission = 'website';

    protected static ?string $module = 'website';

    protected static ?string $slug = 'website/post-categories';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-file-text';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 16;

    public static function getModelLabel(): string
    {
        return __('blog category');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Blog categories');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Translatable::fields('name', 'Name'),
            TextInput::make('slug')->label(__('Address (slug)'))->required()->maxLength(96)->regex('/^[a-z0-9-]+$/')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('tenant_id', tenant()?->getTenantKey())),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->modifyQueryUsing(fn ($query) => $query->withCount('posts'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('slug')->label(__('Address')),
                TextColumn::make('posts_count')->label(__('Posts'))->numeric(),
            ])
            ->recordActions([
                EditAction::make()->mutateRecordDataUsing(fn (array $data, SitePostCategory $record): array => Translatable::fill($data, $record, ['name']))
                    ->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['name'])),
                DeleteAction::make()->disabled(fn (SitePostCategory $record): bool => $record->posts()->exists())->tooltip(__('Move or delete its posts first.')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWebsitePostCategories::route('/')];
    }
}
