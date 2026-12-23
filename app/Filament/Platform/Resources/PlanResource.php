<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Billing\BillingException;
use App\Billing\Gateways;
use App\Enums\BillingInterval;
use App\Enums\PaymentGateway as GatewayKey;
use App\Enums\UsageMetric;
use App\Filament\Platform\PlatformResource;
use App\Models\Currency;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Subscription;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Plans, their prices per currency and interval, the modules they switch on and their limits. */
class PlanResource extends PlatformResource
{
    protected static ?string $model = Plan::class;

    protected static string $permissionModule = 'plans';

    protected static array $permissionAbilities = ['view_any', 'create', 'update'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-layers';

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('plan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Plans');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Plan'))->columns(2)->schema([
                TextInput::make('name')->label(__('Name'))->required()->maxLength(60),
                TextInput::make('key')->label(__('Key'))->required()->alphaDash()->maxLength(64)->unique(ignoreRecord: true)->disabledOn('edit'),
                TextInput::make('tagline')->label(__('Tagline'))->maxLength(120)->columnSpanFull(),
                Textarea::make('description')->label(__('Description'))->rows(2)->maxLength(500)->columnSpanFull(),
                TextInput::make('trial_days')->label(__('Free trial days'))->numeric()->minValue(0)->maxValue(90)->default(14),
                TextInput::make('sort')->label(__('Order'))->numeric()->default(0),
                Toggle::make('is_popular')->label(__('Highlight as most popular')),
                Toggle::make('is_active')->label(__('Offered'))->default(true),
            ]),
            Section::make(__('Modules'))->schema([
                CheckboxList::make('features')->hiddenLabel()->columns(2)
                    ->options(fn (): array => PlanFeature::query()->where('type', 'flag')->orderBy('sort')->get()->mapWithKeys(fn (PlanFeature $f): array => [$f->key => $f->name])->all())
                    ->formatStateUsing(fn ($state): array => array_keys(array_filter((array) $state, fn ($on): bool => $on === true)))
                    ->dehydrateStateUsing(fn ($state): array => array_fill_keys((array) $state, true)),
            ]),
            Section::make(__('Limits'))->description(__('Leave empty for unlimited.'))->columns(3)->schema(
                array_map(fn (UsageMetric $m) => TextInput::make('limits.'.$m->value)->label(ucfirst($m->label()))->numeric()->minValue(0)
                    ->dehydrateStateUsing(fn ($state): ?int => $state === null || $state === '' ? null : (int) $state), UsageMetric::cases()),
            ),
            Section::make(__('Prices'))->schema([
                Repeater::make('prices')->relationship()->hiddenLabel()->columns(4)->defaultItems(0)->addActionLabel(__('Add price'))
                    ->schema([
                        Select::make('interval')->label(__('Billing'))->required()
                            ->options(collect(BillingInterval::cases())->mapWithKeys(fn (BillingInterval $i): array => [$i->value => __(ucfirst($i->value))])->all()),
                        Select::make('currency_code')->label(__('Currency'))->required()->searchable()
                            ->options(fn (): array => Currency::query()->where('is_active', true)->orderBy('code')->pluck('code', 'code')->all()),
                        TextInput::make('amount_minor')->label(__('Price'))->required()->numeric()->minValue(0)
                            ->formatStateUsing(fn ($state, Get $get): ?string => $state === null ? null : (new Money((int) $state, (string) ($get('currency_code') ?: 'USD')))->toDecimal())
                            ->dehydrateStateUsing(fn ($state, Get $get): int => Money::fromDecimal((string) $state, (string) ($get('currency_code') ?: 'USD'))->minor),
                        Toggle::make('is_active')->label(__('Offered'))->default(true)->inline(false),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('prices')->addSelect(['live_count' => Subscription::withoutTenancy()->selectRaw('count(*)')->whereColumn('subscriptions.plan_id', 'plans.id')->whereIn('status', ['trialing', 'active', 'past_due'])]))
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label(__('Plan'))->description(fn (Plan $record): ?string => $record->tagline),
                // One price per line, grouped by currency, so the list never wraps mid-value.
                TextColumn::make('prices')->label(__('Prices'))->html()
                    ->state(fn (Plan $record): string => $record->prices->where('is_active', true)
                        ->sortBy(['currency_code', 'interval'])->groupBy('currency_code')
                        ->map(fn ($group, string $currency): string => '<div class="mb-1 leading-tight">'
                            .'<span class="text-xs font-semibold uppercase text-gray-500">'.e($currency).'</span>'
                            .$group->sortBy('interval')->map(fn ($p): string => '<div class="tabular-nums">'.e($p->amount()->format().' / '.$p->interval->abbr()).'</div>')->implode('')
                            .'</div>')->implode('') ?: '—'),
                TextColumn::make('live_count')->label(__('Restaurants'))->numeric(),
                IconColumn::make('is_popular')->label(__('Popular'))->boolean(),
                IconColumn::make('is_active')->label(__('Offered'))->boolean(),
                TextColumn::make('gateway_ids')->label(__('Synced'))->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Plan $record): string => implode(', ', array_keys(array_filter($record->gateway_ids ?? []))) ?: '—'),
            ])
            ->headerActions([
                Action::make('syncAll')->label(__('Sync all plans to gateways'))->icon('lucide-refresh-cw')->authorize(fn (): bool => self::allowed('plans.sync_gateways'))
                    ->requiresConfirmation()
                    ->modalDescription(__('Creates or updates products and recurring prices at every enabled gateway. Changed amounts get a new gateway price; existing subscribers keep theirs.'))
                    ->action(fn () => self::sync(Plan::query()->with('prices')->get()->all())),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('sync')->label(__('Sync'))->icon('lucide-refresh-cw')->authorize(fn (): bool => self::allowed('plans.sync_gateways'))->action(fn (Plan $record) => self::sync([$record])),
            ]);
    }

    /** @param list<Plan> $plans */
    private static function sync(array $plans): void
    {
        $gateways = app(Gateways::class);
        $done = [];
        $errors = [];
        foreach ($gateways->available() as $key) {
            foreach ($plans as $plan) {
                try {
                    $gateways->get($key)->syncPlan($plan);
                    $done[$key->value] = true;
                } catch (BillingException $e) {
                    $errors[] = $plan->name.' · '.$key->value.': '.$e->getMessage();
                }
            }
        }

        $errors === [] && $done !== []
            ? Notification::make()->title(__('Synced to :gateways.', ['gateways' => implode(', ', array_map(fn (string $g): string => GatewayKey::from($g)->name, array_keys($done)))]))->success()->send()
            : Notification::make()->title($done === [] && $errors === [] ? __('No gateway is set up yet.') : __('Some plans did not sync.'))->body(implode("\n", $errors))->danger()->send();
    }

    public static function getPages(): array
    {
        return ['index' => PlanResource\ManagePlans::route('/')];
    }
}
