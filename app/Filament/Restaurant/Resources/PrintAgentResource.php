<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\PrintAgentResource\ManagePrintAgents;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\PrintAgent;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

/** Print agents: one per branch computer. The token is shown once; store it in the agent's settings. */
class PrintAgentResource extends RestaurantResource
{
    protected static ?string $model = PrintAgent::class;

    protected static string $permission = 'printers';

    protected static ?string $module = 'pos';

    protected static ?string $slug = 'print-agents';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-server';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 150;

    public static function getModelLabel(): string
    {
        return __('print agent');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Print agents');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            FloorResource::branchField(),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(64)->placeholder(__('Kitchen PC')),
        ]);
    }

    /** Makes a new token, stores only its hash, and shows it once. */
    public static function issueToken(PrintAgent $agent): void
    {
        $token = 'pa_'.Str::random(40);
        $agent->forceFill(['token_hash' => hash('sha256', $token)])->save();

        Notification::make()->success()->persistent()->title(__('Agent token'))
            ->body(__('Copy it into the print agent now; it will not be shown again: :token', ['token' => $token]))
            ->send();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('branch')->withCount('printers'))
            ->columns([
                TextColumn::make('name')->label(__('Agent')),
                TextColumn::make('branch.name')->label(__('Branch')),
                TextColumn::make('printers_count')->label(__('Printers'))->numeric(),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->state(fn (PrintAgent $a): string => $a->isOnline() ? __('Online') : __('Offline'))
                    ->color(fn (PrintAgent $a): string => $a->isOnline() ? 'success' : 'gray'),
                TextColumn::make('last_seen_at')->label(__('Last seen'))->since()->placeholder(__('Never')),
                TextColumn::make('version')->label(__('Version'))->placeholder('—'),
            ])
            ->recordActions([
                Action::make('token')->label(__('New token'))->icon('lucide-key-round')->requiresConfirmation()
                    ->modalDescription(__('The old token stops working at once.'))
                    ->action(fn (PrintAgent $a) => static::issueToken($a)),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePrintAgents::route('/')];
    }
}
