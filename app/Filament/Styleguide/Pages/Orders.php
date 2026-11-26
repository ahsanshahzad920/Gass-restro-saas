<?php

declare(strict_types=1);

namespace App\Filament\Styleguide\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class Orders extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-bell-ring';

    protected static ?string $slug = 'orders';

    protected static ?int $navigationSort = -1;

    protected string $view = 'filament.styleguide-orders';

    /** @var array<string, mixed> */
    public array $data = ['name' => 'Charcoal lime chicken', 'category' => 'coals', 'description' => null, 'active' => true];

    public static function getNavigationBadge(): string
    {
        return '7';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Dish')->columns(2)->schema([
                TextInput::make('name')->label('Dish name')->required(),
                Select::make('category')->native()->options(['coals' => 'From the coals', 'small' => 'Small plates']),
                Textarea::make('description')->rows(2)->columnSpanFull()->helperText('One or two sentences read best on a phone.'),
                Toggle::make('active')->label('On the menu today'),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => [
                1 => ['number' => 1042, 'guest' => 'Hina Qureshi', 'status' => 'Cooking', 'total' => '$38.50'],
                2 => ['number' => 1041, 'guest' => 'Table 7', 'status' => 'New', 'total' => '$24.00'],
                3 => ['number' => 1039, 'guest' => 'Tom Adeyemi', 'status' => 'Late', 'total' => '$16.50'],
            ])
            ->columns([
                TextColumn::make('number')->label('Order')->weight('bold'),
                TextColumn::make('guest'),
                TextColumn::make('status')->badge()->color(fn (string $state): string => ['Cooking' => 'warning', 'New' => 'gray', 'Late' => 'danger'][$state] ?? 'gray')
                    ->icon(fn (string $state): string => ['Cooking' => 'lucide-contrast', 'New' => 'lucide-circle', 'Late' => 'lucide-triangle-alert'][$state] ?? 'lucide-circle'),
                TextColumn::make('total')->alignEnd(),
            ])
            ->recordActions([ActionGroup::make([Action::make('print')->icon('lucide-printer'), Action::make('cancel')->icon('lucide-trash-2')->color('danger')->requiresConfirmation()])->label('More')])
            ->paginated(false);
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('notify')->label('Show a message')->color('gray')->action(fn () => Notification::make()->title('Dish saved')->success()->send()),
            Action::make('add')->label('Add a dish')->icon('lucide-plus')->schema([TextInput::make('name')->required()])->action(fn () => null),
        ];
    }
}
