<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\OnlineMenuResource\ManageOnlineMenus;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\OnlineMenu;
use App\Support\Tables\Qr;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/** Public menu addresses (/menu/{slug}). The default one is where table QR codes land. */
class OnlineMenuResource extends RestaurantResource
{
    protected static ?string $model = OnlineMenu::class;

    protected static string $permission = 'menus';

    protected static ?string $module = 'catalog';

    protected static ?string $slug = 'online-menus';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-qr-code';

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 50;

    public static function getModelLabel(): string
    {
        return __('online menu');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Online menus');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96)->live(onBlur: true)
                ->afterStateUpdated(fn (Set $set, ?string $state, ?OnlineMenu $record) => $record === null ? $set('slug', Str::slug((string) $state)) : null),
            Select::make('menu_id')->label(__('Menu'))->relationship('menu', 'name', fn (Builder $query) => $query->where('is_online', true))->required()->native(),
            TextInput::make('slug')->label(__('Web address'))->prefix('/menu/')->required()->alphaDash()->maxLength(64)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('tenant_id', tenant()?->getTenantKey())),
            Toggle::make('is_active')->label(__('Active'))->default(true),
            Toggle::make('is_default')->label(__('Use for table QR codes'))->helperText(__('Table QR codes open this menu with the table attached.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('menu'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('menu.name')->label(__('Menu')),
                TextColumn::make('slug')->label(__('Address'))->formatStateUsing(fn (OnlineMenu $r): string => $r->url())->copyable()->limit(45),
                IconColumn::make('is_default')->label(__('Table QR'))->boolean(),
                ToggleColumn::make('is_active')->label(__('Active'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->recordActions([
                Action::make('qr')->label(__('View QR code'))->icon('lucide-qr-code')->modalSubmitAction(false)->modalWidth('2xl')
                    ->modalContent(fn (OnlineMenu $r): HtmlString => new HtmlString(view('filament.restaurant.online-menu-qr', [
                        'menu' => $r, 'url' => $r->url(), 'svg' => Qr::svg($r->url()), 'png' => base64_encode(Qr::png($r->url())),
                    ])->render())),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageOnlineMenus::route('/')];
    }
}
