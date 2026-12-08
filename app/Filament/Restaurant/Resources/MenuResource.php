<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\MenuResource\ManageMenus;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Menu;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use UnitEnum;

class MenuResource extends RestaurantResource
{
    protected static ?string $model = Menu::class;

    protected static string $permission = 'menus';

    protected static ?string $module = 'catalog';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-book-open';

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('menu');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Menus');
    }

    public static function form(Schema $schema): Schema
    {
        $days = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];

        return $schema->components([
            Section::make(__('Menu'))->columns(3)->columnSpanFull()->schema([
                Translatable::fields('name', 'Name'),
                Translatable::fields('description', 'Description', textarea: true, required: false),
                Toggle::make('is_online')->label(__('Online and table QR'))->default(true),
                Toggle::make('is_pos')->label(__('On the POS'))->default(true),
                Toggle::make('is_active')->label(__('Active'))->default(true),
            ]),
            Section::make(__('Where and when'))->columns(2)->columnSpanFull()->schema([
                CheckboxList::make('branches')->label(__('Branches'))->relationship('branches', 'name')
                    ->helperText(__('None ticked means every branch.')),
                CheckboxList::make('categories')->label(__('Categories'))->relationship('categories', 'name')->columns(2)->searchable(),
                Repeater::make('hours')->label(__('Opening hours'))->relationship('hours')->columnSpanFull()->defaultItems(0)
                    ->helperText(__('No hours means the menu is available all day. Hours ending before they start run past midnight.'))
                    ->schema([
                        CheckboxList::make('weekdays')->label(__('Days'))->options($days)->required()->columnSpanFull()
                            ->columns(['default' => 4, 'md' => 7])->gridDirection('row'),
                        TimePicker::make('starts_at')->label(__('From'))->seconds(false)->required(),
                        TimePicker::make('ends_at')->label(__('Until'))->seconds(false)->required(),
                    ])->columns(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->modifyQueryUsing(fn ($query) => $query->withCount('categories')->with('branches'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                IconColumn::make('is_online')->label(__('Online'))->boolean(),
                IconColumn::make('is_pos')->label(__('POS'))->boolean(),
                TextColumn::make('branches.name')->label(__('Branches'))->badge()->color('gray')->placeholder(__('All branches')),
                TextColumn::make('categories_count')->label(__('Categories'))->numeric(),
                ToggleColumn::make('is_active')->label(__('Active'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([
                EditAction::make()->mutateRecordDataUsing(fn (array $data, Menu $record): array => Translatable::fill($data, $record, ['name', 'description']))
                    ->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['name', 'description'])),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMenus::route('/')];
    }
}
