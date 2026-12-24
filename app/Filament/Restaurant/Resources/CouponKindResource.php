<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Enums\CouponType;
use App\Enums\OrderType;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Coupon;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Discounts, vouchers and promotions share one table and one set of rules.
 * Manual discounts are picked at the till, vouchers need a code, promotions apply by themselves.
 */
abstract class CouponKindResource extends RestaurantResource
{
    protected static ?string $model = Coupon::class;

    protected static string $permission = 'discounts';

    protected static ?string $module = 'growth';

    protected static string $kind;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('kind', static::$kind);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data): array
    {
        $data['kind'] = static::$kind;
        $data['code'] = strtoupper(trim((string) ($data['code'] ?? ''))) ?: strtoupper(static::$kind.'-'.Str::random(8));
        $data['rules'] = array_filter([
            'weekdays' => array_values($data['rule_weekdays'] ?? []), 'from' => $data['rule_from'] ?? null, 'until' => $data['rule_until'] ?? null,
            'category_ids' => array_map(intval(...), $data['rule_categories'] ?? []), 'product_ids' => array_map(intval(...), $data['rule_products'] ?? []),
        ]);
        unset($data['rule_weekdays'], $data['rule_from'], $data['rule_until'], $data['rule_categories'], $data['rule_products']);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fill(array $data, Coupon $record): array
    {
        $rules = (array) ($record->getAttribute('rules') ?? []);

        return [...$data, 'rule_weekdays' => $rules['weekdays'] ?? [], 'rule_from' => $rules['from'] ?? null, 'rule_until' => $rules['until'] ?? null,
            'rule_categories' => $rules['category_ids'] ?? [], 'rule_products' => $rules['product_ids'] ?? []];
    }

    public static function form(Schema $schema): Schema
    {
        $days = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];

        // One column at the top level so the Section cards stack full width; each lays out its own
        // fields in 2–3 columns (otherwise the sections share a narrow grid and labels wrap per letter).
        return $schema->columns(1)->components([
            Section::make(__('Offer'))->columnSpanFull()->columns(3)->schema([
                TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
                TextInput::make('code')->label(__('Code'))->maxLength(40)->visible(static::$kind === 'voucher')->required(static::$kind === 'voucher')
                    ->extraInputAttributes(['style' => 'text-transform:uppercase'])
                    ->helperText(__('Guests type this. Generate many single-use codes from the list.'))
                    // Case-insensitive, per-tenant uniqueness surfaced as a field error (not a silent DB clash).
                    ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                        if (blank($value)) {
                            return;
                        }
                        $exists = \App\Models\Coupon::query()->whereRaw('UPPER(code) = ?', [strtoupper(trim((string) $value))])
                            ->when($get('id'), fn ($q, $id) => $q->whereKeyNot($id))->exists();
                        if ($exists) {
                            $fail(__('A voucher with this code already exists (codes are case-insensitive).'));
                        }
                    }),
                Select::make('type')->label(__('Type'))->native()->required()->live()->default(CouponType::Percentage->value)
                    ->options([CouponType::Percentage->value => __('Percent off'), CouponType::FixedAmount->value => __('Amount off')]),
                TextInput::make('percent')->label(__('Percent'))->numeric()->minValue(1)->maxValue(100)->suffix('%')
                    ->visible(fn (Get $get): bool => $get('type') === CouponType::Percentage->value)->required(fn (Get $get): bool => $get('type') === CouponType::Percentage->value),
                Money::field('amount_minor', 'Amount')->visible(fn (Get $get): bool => $get('type') === CouponType::FixedAmount->value)
                    ->required(fn (Get $get): bool => $get('type') === CouponType::FixedAmount->value),
                Money::field('max_discount_minor', 'Most it can take off'),
                // Minimum spend has no "no value" — a blank field means 0, not null (the column is not nullable).
                Money::field('min_order_minor', 'Minimum spend')->default(0)
                    ->dehydrateStateUsing(fn ($state): int => $state === null || $state === '' ? 0 : Money::toMinor($state)),
                Toggle::make('is_active')->label(__('Active'))->default(true),
            ]),
            Section::make(__('When and for what'))->columnSpanFull()->columns(3)->schema([
                DateTimePicker::make('starts_at')->label(__('Starts'))->seconds(false)->extraInputAttributes(['style' => 'min-width:12rem']),
                DateTimePicker::make('ends_at')->label(__('Ends'))->seconds(false)->after('starts_at')->extraInputAttributes(['style' => 'min-width:12rem']),
                CheckboxList::make('order_types')->label(__('Order types'))->options(collect(OrderType::cases())->mapWithKeys(fn ($t) => [$t->value => __(ucfirst(str_replace('_', ' ', $t->value)))])->all())
                    ->helperText(__('None ticked means every kind of order.')),
                // Day chips across one row; category list in 3 columns + searchable.
                CheckboxList::make('rule_weekdays')->label(__('Days'))->options($days)->columns(7)->gridDirection('row')->columnSpanFull()->helperText(__('None ticked means every day.')),
                TimePicker::make('rule_from')->label(__('From'))->seconds(false)->extraInputAttributes(['style' => 'min-width:12rem']),
                TimePicker::make('rule_until')->label(__('Until'))->seconds(false)->extraInputAttributes(['style' => 'min-width:12rem']),
                CheckboxList::make('rule_categories')->label(__('Only these categories'))->columns(3)->searchable()->columnSpanFull()
                    ->options(fn (): array => MenuCategory::query()->orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name])->all()),
                Select::make('rule_products')->label(__('Only these products'))->multiple()->searchable()->columnSpanFull()
                    ->options(fn (): array => MenuItem::query()->orderBy('search_name')->get()->mapWithKeys(fn ($m) => [$m->id => $m->name])->all()),
            ]),
            Section::make(__('Limits'))->columnSpanFull()->columns(2)->visible(static::$kind !== 'promotion')->schema([
                TextInput::make('max_uses')->label(__('Uses in total'))->integer()->minValue(1),
                TextInput::make('max_uses_per_customer')->label(__('Uses per customer'))->integer()->minValue(1)->helperText(__('Needs the customer to be chosen at checkout.')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(['name', 'code'])->description(fn (Coupon $c): ?string => static::$kind === 'voucher' ? $c->code : null),
                TextColumn::make('value')->label(__('Value'))->state(fn (Coupon $c): string => $c->type === CouponType::Percentage ? rtrim(rtrim((string) $c->percent, '0'), '.').'%' : Money::format((int) $c->amount_minor)),
                TextColumn::make('used_count')->label(__('Used'))->numeric()->description(fn (Coupon $c): ?string => $c->max_uses ? __('of :n', ['n' => $c->max_uses]) : null),
                TextColumn::make('ends_at')->label(__('Ends'))->dateTime()->placeholder(__('No end')),
                ToggleColumn::make('is_active')->label(__('Active'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([
                EditAction::make()->modalWidth(\Filament\Support\Enums\Width::FourExtraLarge)
                    ->mutateRecordDataUsing(fn (array $data, Coupon $record): array => static::fill($data, $record))
                    ->mutateDataUsing(fn (array $data): array => static::prepare($data)),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }
}
