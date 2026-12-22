<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\PrinterResource\ManagePrinters;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\MenuCategory;
use App\Models\Printer;
use App\Models\PrintJob;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class PrinterResource extends RestaurantResource
{
    protected static ?string $model = Printer::class;

    protected static string $permission = 'printers';

    protected static ?string $module = 'pos';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-printer';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 160;

    public static function getModelLabel(): string
    {
        return __('printer');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Printers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            FloorResource::branchField()->live(),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(64)->placeholder(__('Grill printer')),
            Select::make('type')->label(__('Prints'))->required()->native()->live()->options(['receipt' => __('Receipts'), 'kitchen' => __('Kitchen tickets')]),
            Select::make('print_agent_id')->label(__('Print agent'))->required()->native()
                ->relationship('agent', 'name', fn ($query, Get $get) => $query->where('branch_id', $get('branch_id'))),
            Select::make('connection')->label(__('Connected by'))->required()->native()->live()->default('network')->options(['network' => __('Network (IP address)'), 'usb' => __('USB on the agent computer')]),
            Select::make('paper_mm')->label(__('Paper'))->required()->native()->default(80)->options([80 => '80 mm', 58 => '58 mm']),
            TextInput::make('host')->label(__('IP address'))->ip()->visible(fn (Get $get): bool => $get('connection') === 'network')->required(fn (Get $get): bool => $get('connection') === 'network'),
            TextInput::make('port')->label(__('Port'))->integer()->default(9100)->visible(fn (Get $get): bool => $get('connection') === 'network'),
            Toggle::make('is_active')->label(__('Active'))->default(true),
            CheckboxList::make('category_ids')->label(__('Only print these categories'))->columns(3)->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('type') === 'kitchen')->helperText(__('None ticked prints every kitchen item.'))
                ->options(fn (): array => MenuCategory::query()->orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name])->all()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'agent']))
            ->columns([
                TextColumn::make('name')->label(__('Printer'))->searchable(),
                TextColumn::make('type')->label(__('Prints'))->badge()->formatStateUsing(fn (string $state): string => $state === 'kitchen' ? __('Kitchen tickets') : __('Receipts')),
                TextColumn::make('branch.name')->label(__('Branch')),
                TextColumn::make('where')->label(__('Address'))->state(fn (Printer $p): string => $p->connection === 'usb' ? __('USB') : $p->host.':'.$p->port),
                TextColumn::make('paper_mm')->label(__('Paper'))->suffix(' mm'),
                TextColumn::make('agent.name')->label(__('Agent'))->placeholder('—'),
                ToggleColumn::make('is_active')->label(__('Active')),
            ])
            ->recordActions([
                Action::make('test')->label(__('Print test'))->icon('lucide-printer')
                    ->action(function (Printer $p): void {
                        PrintJob::query()->create(['printer_id' => $p->id, 'kind' => $p->type, 'content' => __('Test page from :name', ['name' => tenant()->name ?? ''])."\n".now()->format('d/m/Y H:i')."\n\n\n", 'status' => 'queued']);
                        Notification::make()->success()->title(__('Test page queued'))->body(__('It prints when the agent next checks in.'))->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePrinters::route('/')];
    }
}
