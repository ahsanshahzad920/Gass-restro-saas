<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Enums\DeliveryZoneType;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\DeliveryZoneResource\ManageDeliveryZones;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\DeliveryZone;
use App\Support\Delivery\Delivery;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\View;
use UnitEnum;

/**
 * Owner UI for in-house delivery zones (radius or polygon), each with its own fee, minimum, free-over
 * threshold and ETA. Matching and quoting live in App\Support\Delivery\Delivery.
 */
final class DeliveryZoneResource extends RestaurantResource
{
    protected static ?string $model = DeliveryZone::class;

    protected static string $permission = 'branches';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-map-pin';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 115;

    public static function getNavigationLabel(): string
    {
        return __('Delivery zones');
    }

    public static function getModelLabel(): string
    {
        return __('delivery zone');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Zone name'))->required()->maxLength(80)->placeholder(__('e.g. Inner city (5 km)')),
            Select::make('branch_id')->label(__('Branch'))->required()
                ->options(fn (): array => Branch::query()->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all())
                ->default(fn (): ?int => Branch::query()->where('is_default', true)->value('id') ?? Branch::query()->value('id')),
            Select::make('type')->label(__('Shape'))->required()->live()->selectablePlaceholder(false)
                ->default(DeliveryZoneType::Radius->value)
                ->options([DeliveryZoneType::Radius->value => __('Radius around the branch'), DeliveryZoneType::Polygon->value => __('Drawn area (polygon)')]),
            TextInput::make('priority')->label(__('Priority'))->integer()->default(0)->minValue(0)
                ->helperText(__('Lower number wins when zones overlap.')),

            \Filament\Forms\Components\Placeholder::make('branch_no_location')
                ->hiddenLabel()->columnSpanFull()
                ->content(fn (): \Illuminate\Support\HtmlString => new \Illuminate\Support\HtmlString('<span class="text-warning-600">'.e(__('This branch has no latitude/longitude. Set it under Branches (use “Geocode from address”) before a radius zone will work.')).'</span>'))
                ->visible(fn (Get $get): bool => self::branchHasNoLocation($get('branch_id'))),

            \Filament\Forms\Components\Placeholder::make('branch_delivery_off')
                ->hiddenLabel()->columnSpanFull()
                ->content(fn (): \Illuminate\Support\HtmlString => new \Illuminate\Support\HtmlString('<span class="text-warning-600">'.e(__('This branch is not set to take delivery orders. Turn on “Take delivery orders” under Branches, or this zone will not be used.')).'</span>'))
                ->visible(fn (Get $get): bool => self::branchDeliveryOff($get('branch_id'))),

            TextInput::make('radius_meters')->label(__('Radius (km)'))->numeric()->minValue(0.1)->step('0.1')
                ->visible(fn (Get $get): bool => $get('type') === DeliveryZoneType::Radius->value)
                ->required(fn (Get $get): bool => $get('type') === DeliveryZoneType::Radius->value)
                ->helperText(__('Measured from the branch address. Set the branch latitude/longitude under Branches.'))
                ->formatStateUsing(fn ($state) => $state === null ? null : round(((int) $state) / 1000, 2))
                ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round(((float) $state) * 1000))
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    if ($get('type') === DeliveryZoneType::Radius->value && self::branchHasNoLocation($get('branch_id'))) {
                        $fail(__('Set this branch’s location before saving a radius zone.'));
                    }
                }),

            Textarea::make('polygon')->label(__('Polygon points'))->rows(4)->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('type') === DeliveryZoneType::Polygon->value)
                ->required(fn (Get $get): bool => $get('type') === DeliveryZoneType::Polygon->value)
                ->placeholder('[[48.86,2.33],[48.87,2.35],[48.85,2.36]]')
                ->helperText(__('A list of [latitude, longitude] points (at least 3). The area closes automatically.'))
                ->formatStateUsing(fn ($state): string => is_array($state) ? (string) json_encode($state) : (string) $state)
                ->dehydrateStateUsing(fn ($state) => self::parsePolygon($state))
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                    if (self::parsePolygon($value) === null) {
                        $fail(__('Enter at least 3 valid [latitude, longitude] points as JSON.'));
                    }
                }),

            // fee_minor and min_order_minor are not nullable: a blank field means 0 (free / no minimum).
            Money::field('fee_minor', 'Delivery fee')->default(0)
                ->dehydrateStateUsing(fn ($state): int => $state === null || $state === '' ? 0 : Money::toMinor($state)),
            TextInput::make('eta_minutes')->label(__('Estimated time (minutes)'))->integer()->minValue(0)->default(30),
            Money::field('min_order_minor', 'Minimum order (optional)')->default(0)
                ->dehydrateStateUsing(fn ($state): int => $state === null || $state === '' ? 0 : Money::toMinor($state)),
            Money::field('free_over_minor', 'Free delivery above (optional)'),
            Toggle::make('is_active')->label(__('Active'))->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('priority', 'desc')
            ->reorderable('priority')
            ->columns([
                TextColumn::make('name')->label(__('Zone'))->searchable()->sortable(),
                TextColumn::make('branch.name')->label(__('Branch'))->sortable()
                    ->description(fn (DeliveryZone $r): ?string => $r->branch && $r->branch->latitude === null ? __('Branch has no location') : null),
                TextColumn::make('location_flag')->label('')->badge()->color('warning')
                    ->state(fn (DeliveryZone $r): ?string => $r->type === DeliveryZoneType::Radius && $r->branch && $r->branch->latitude === null ? __('No location') : null),
                TextColumn::make('type')->label(__('Shape'))->badge()
                    ->formatStateUsing(fn (DeliveryZoneType $state): string => $state === DeliveryZoneType::Radius ? __('Radius') : __('Polygon')),
                Money::column('fee_minor', 'Fee'),
                Money::column('min_order_minor', 'Min order'),
                Money::column('free_over_minor', 'Free over'),
                TextColumn::make('eta_minutes')->label(__('ETA'))->suffix(' min')->alignEnd(),
                TextColumn::make('priority')->label(__('Priority'))->alignEnd()->sortable(),
                IconColumn::make('is_active')->label(__('Active'))->boolean()->sortable(),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label(__('Branch'))
                    ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                \Filament\Actions\EditAction::make()->mutateDataUsing(fn (array $data): array => self::normalise($data))
                    ->after(function (DeliveryZone $record): void {
                        if ($record->is_active && ($other = self::overlapsAnother($record)) !== null) {
                            Notification::make()->title(__('Zones overlap'))
                                ->body(__('“:a” overlaps “:b”. The lower priority number wins where they meet.', ['a' => $record->name, 'b' => $other]))
                                ->warning()->persistent()->send();
                        }
                    }),
                \Filament\Actions\DeleteAction::make(),
            ]);
    }

    public static function branchHasNoLocation(mixed $branchId): bool
    {
        if (empty($branchId)) {
            return false;
        }
        $b = Branch::query()->find($branchId);

        return $b !== null && ($b->latitude === null || $b->longitude === null);
    }

    public static function branchDeliveryOff(mixed $branchId): bool
    {
        if (empty($branchId)) {
            return false;
        }
        $b = Branch::query()->find($branchId);

        return $b !== null && ! (bool) $b->accepts_delivery;
    }

    /** The name of another active zone of the same branch whose area overlaps this one, or null. */
    public static function overlapsAnother(DeliveryZone $zone): ?string
    {
        foreach (DeliveryZone::query()->where('branch_id', $zone->branch_id)->where('is_active', true)->whereKeyNot($zone->getKey())->get() as $other) {
            if (self::bboxIntersect(self::zoneBbox($zone), self::zoneBbox($other))) {
                return (string) $other->name;
            }
        }

        return null;
    }

    /** @return array{0: float, 1: float, 2: float, 3: float}|null [minLat, minLng, maxLat, maxLng] */
    private static function zoneBbox(DeliveryZone $zone): ?array
    {
        if ($zone->type === DeliveryZoneType::Polygon && $zone->min_latitude !== null) {
            return [(float) $zone->min_latitude, (float) $zone->min_longitude, (float) $zone->max_latitude, (float) $zone->max_longitude];
        }
        $b = $zone->branch;
        if ($zone->type === DeliveryZoneType::Radius && $b?->latitude !== null && $zone->radius_meters !== null) {
            $dLat = ((int) $zone->radius_meters) / 111320;
            $dLng = $dLat / max(0.1, cos(deg2rad((float) $b->latitude)));

            return [(float) $b->latitude - $dLat, (float) $b->longitude - $dLng, (float) $b->latitude + $dLat, (float) $b->longitude + $dLng];
        }

        return null;
    }

    private static function bboxIntersect(?array $a, ?array $b): bool
    {
        return $a !== null && $b !== null && $a[0] <= $b[2] && $a[2] >= $b[0] && $a[1] <= $b[3] && $a[3] >= $b[1];
    }

    /** Keep radius/polygon fields consistent and derive the polygon's bounding box for fast pre-filtering. */
    public static function normalise(array $data): array
    {
        if (($data['type'] ?? null) === DeliveryZoneType::Radius->value) {
            $data['polygon'] = null;
            $data['min_latitude'] = $data['max_latitude'] = $data['min_longitude'] = $data['max_longitude'] = null;
        } elseif (($data['type'] ?? null) === DeliveryZoneType::Polygon->value && is_array($data['polygon'] ?? null)) {
            $data['radius_meters'] = null;
            $lats = array_column($data['polygon'], 0);
            $lngs = array_column($data['polygon'], 1);
            $data['min_latitude'] = min($lats);
            $data['max_latitude'] = max($lats);
            $data['min_longitude'] = min($lngs);
            $data['max_longitude'] = max($lngs);
        }

        return $data;
    }

    /** "Test an address": geocode it and report which zone (if any) would take the order. */
    public static function testAddressAction(): Action
    {
        return Action::make('testAddress')->label(__('Test an address'))->icon('lucide-map-pin')->color('gray')
            ->schema([
                Select::make('branch_id')->label(__('Branch'))->required()
                    ->options(fn (): array => Branch::query()->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all())
                    ->default(fn (): ?int => Branch::query()->where('is_default', true)->value('id')),
                TextInput::make('street')->label(__('Street address'))->required(),
                TextInput::make('city')->label(__('Suburb or city')),
                TextInput::make('postcode')->label(__('Postcode')),
            ])
            ->action(function (array $data): void {
                $branch = Branch::query()->find($data['branch_id']);
                if (! $branch instanceof Branch) {
                    return;
                }
                $country = (string) (tenant()?->getAttribute('country_code') ?: '');
                $q = app(Delivery::class)->quote($branch, ['street' => $data['street'], 'city' => $data['city'] ?? '', 'postcode' => $data['postcode'] ?? '', 'country' => $country], 0);
                if ($q['available']) {
                    Notification::make()->title(__('In the :zone zone', ['zone' => $q['zone']]))
                        ->body(__('Fee :fee · about :eta min · minimum :min', ['fee' => Money::format((int) $q['fee']), 'eta' => $q['eta'] ?? '—', 'min' => Money::format((int) $q['min'])]))
                        ->success()->persistent()->send();
                } else {
                    Notification::make()->title(__('No delivery'))->body($q['reason'] ?? __('That address is not in any zone.'))->warning()->persistent()->send();
                }
            });
    }

    /**
     * Parse the polygon textarea into a clean list of [lat, lng] float pairs, or null when invalid (< 3 points).
     *
     * @return list<array{0: float, 1: float}>|null
     */
    public static function parsePolygon(mixed $value): ?array
    {
        $data = is_array($value) ? $value : json_decode((string) $value, true);
        if (! is_array($data)) {
            return null;
        }
        $points = [];
        foreach ($data as $p) {
            if (! is_array($p) || ! isset($p[0], $p[1]) || ! is_numeric($p[0]) || ! is_numeric($p[1])) {
                return null;
            }
            $points[] = [(float) $p[0], (float) $p[1]];
        }

        return count($points) >= 3 ? $points : null;
    }

    public static function getPages(): array
    {
        return ['index' => ManageDeliveryZones::route('/')];
    }
}
