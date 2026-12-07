<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\RestaurantResource;
use App\Filament\Support\Autofill;
use App\Models\Branch;
use App\Models\Integration;
use App\Models\MenuItem;
use App\Support\Delivery\Aggregators;
use App\Support\Delivery\FakeUberEatsDriver;
use App\Support\Delivery\UberDirect;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Throwable;
use UnitEnum;

/** Connect a branch to Uber Eats (live with partner credentials, or the fake driver to try it out). */
class DeliveryApps extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-bike';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 120;

    protected static ?string $slug = 'delivery-apps';

    protected string $view = 'filament.restaurant.table-page';

    public static function getNavigationLabel(): string
    {
        return __('Delivery apps');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('delivery') && (auth()->user()?->can('integrations.manage') ?? false);
    }

    /** @return list<mixed> */
    private function fields(): array
    {
        return [
            Select::make('provider')->label(__('App'))->options(Aggregators::providers())->default('uber_eats')->required()->native(),
            Select::make('branch_id')->label(__('Branch'))->options(fn (): array => Branch::query()->where('is_active', true)->pluck('name', 'id')->all())->required()->native(),
            Select::make('driver')->label(__('Mode'))->options(['fake' => __('Try it out (nothing is sent)'), 'live' => __('Live')])->default('fake')->required()->native(),
            TextInput::make('client_id')->label(__('Client ID'))->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true),
            TextInput::make('client_secret')->label(__('Client secret'))->password()->revealable()->autocomplete('new-password')->extraInputAttributes(Autofill::IGNORE, merge: true)->helperText(__('Saved encrypted. Leave empty to keep the saved one.')),
            TextInput::make('store_id')->label(__('Store ID')),
            Toggle::make('is_enabled')->label(__('Take orders'))->default(true),
        ];
    }

    /** @param array<string, mixed> $data */
    private function save(Integration $integration, array $data): void
    {
        $config = $integration->config ?? [];
        foreach (['client_id', 'store_id'] as $key) {
            $config[$key] = $data[$key] ?? null;
        }
        if (filled($data['client_secret'] ?? null)) {
            $config['client_secret'] = $data['client_secret'];
        }

        $integration->forceFill(['provider' => $data['provider'], 'branch_id' => $data['branch_id'], 'driver' => $data['driver'], 'is_enabled' => (bool) $data['is_enabled'], 'config' => $config])->save();
        activity('settings')->causedBy(auth()->user())->performedOn($integration)->event('integration.saved')->withProperties(['provider' => $data['provider'], 'driver' => $data['driver']])->log('Delivery app saved');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Integration::query()->where('provider', '!=', UberDirect::PROVIDER)->with('branch'))
            ->columns([
                TextColumn::make('provider')->label(__('App'))->formatStateUsing(fn (string $state): string => Aggregators::providers()[$state] ?? $state),
                TextColumn::make('branch.name')->label(__('Branch')),
                TextColumn::make('driver')->label(__('Mode'))->badge()->formatStateUsing(fn (string $state): string => $state === 'live' ? __('Live') : __('Trying out')),
                IconColumn::make('is_enabled')->label(__('Taking orders'))->boolean(),
                TextColumn::make('webhook')->label(__('Webhook address'))->state(fn (Integration $i): string => route('webhooks.delivery', $i->ulid))->copyable()->limit(40),
                TextColumn::make('menu_synced_at')->label(__('Menu sent'))->since()->placeholder(__('Never')),
                TextColumn::make('last_error')->label(__('Last problem'))->placeholder('—')->limit(40)->color('danger'),
            ])
            ->recordActions([
                Action::make('sync')->label(__('Send menu'))->icon('lucide-refresh-cw')
                    ->action(function (Integration $i): void {
                        try {
                            app(Aggregators::class)->driver($i)->syncMenu($i, MenuItem::query()->where('is_active', true)->get());
                            $i->forceFill(['menu_synced_at' => now(), 'last_error' => null])->save();
                            Notification::make()->success()->title(__('Menu sent'))->send();
                        } catch (Throwable $e) {
                            $i->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 255)])->save();
                            Notification::make()->danger()->title(__('The menu could not be sent'))->body(__('Check the credentials and store ID.'))->send();
                        }
                    }),
                Action::make('test')->label(__('Send a test order'))->icon('lucide-flask-conical')->visible(fn (Integration $i): bool => $i->driver === 'fake')
                    ->action(function (Integration $i): void {
                        $order = app(Aggregators::class)->receive($i, FakeUberEatsDriver::sample(MenuItem::query()->where('is_active', true)->limit(2)->pluck('ulid')->all()));
                        Notification::make()->success()->title(__('Test order #:n is on the kitchen screen', ['n' => $order->daily_number]))->send();
                    }),
                Action::make('edit')->label(__('Edit'))->icon('lucide-pencil')->schema($this->fields())
                    ->fillForm(fn (Integration $i): array => ['provider' => $i->provider, 'branch_id' => $i->branch_id, 'driver' => $i->driver, 'is_enabled' => $i->is_enabled,
                        'client_id' => $i->config['client_id'] ?? null, 'store_id' => $i->config['store_id'] ?? null])
                    ->action(fn (Integration $i, array $data) => $this->save($i, $data)),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('connect')->label(__('Connect an app'))->icon('lucide-plug')->schema($this->fields())->action(fn (array $data) => $this->save(new Integration, $data))];
    }
}
