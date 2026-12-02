<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Support\Settings\TenantSettings;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Reservation rules per branch: on or off, default length, time slots, largest party, notice and booking hours.
 *
 * @property-read Schema $form
 */
class ReservationSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-calendar-cog';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 140;

    protected static ?string $slug = 'reservation-settings';

    protected string $view = 'filament.restaurant.form-page';

    public ?int $branch = null;

    /** @var array<string, mixed> */
    public array $data = [];

    private const array KEYS = ['enabled', 'duration', 'slot_minutes', 'max_party', 'lead_minutes', 'hours'];

    public static function getNavigationLabel(): string
    {
        return __('Reservation settings');
    }

    public function getTitle(): string
    {
        return __('Reservation settings');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('reservations') && (auth()->user()?->can('settings.edit') ?? false);
    }

    public function mount(): void
    {
        $this->branch = Branch::query()->where('is_default', true)->value('id');
        $this->load();
    }

    public function updatedBranch(): void
    {
        $this->load();
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return Branch::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    private function load(): void
    {
        $branch = Branch::query()->find($this->branch);
        $values = [];
        foreach (self::KEYS as $key) {
            $values[$key] = app(TenantSettings::class)->get('reservations.'.$key, $branch);
        }
        $this->form->fill($values);
    }

    public function form(Schema $schema): Schema
    {
        $days = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];

        return $schema->statePath('data')->components([
            Section::make(__('Bookings'))->columns(3)->schema([
                Toggle::make('enabled')->label(__('Take reservations'))->columnSpanFull(),
                TextInput::make('duration')->label(__('Default booking length (minutes)'))->integer()->minValue(15)->maxValue(480)->required(),
                TextInput::make('slot_minutes')->label(__('Booking times every (minutes)'))->integer()->minValue(5)->maxValue(120)->required(),
                TextInput::make('max_party')->label(__('Largest party that can book'))->integer()->minValue(1)->maxValue(200)->required(),
                TextInput::make('lead_minutes')->label(__('Online bookings at least this many minutes ahead'))->integer()->minValue(0)->required(),
            ]),
            Section::make(__('Booking hours'))->description(__('Empty means bookings are taken at any time.'))->schema([
                Repeater::make('hours')->hiddenLabel()->defaultItems(0)->columns(2)->schema([
                    CheckboxList::make('days')->label(__('Days'))->options($days)->columns(7)->required()->columnSpanFull(),
                    TimePicker::make('from')->label(__('From'))->seconds(false)->required(),
                    TimePicker::make('until')->label(__('Last booking at'))->seconds(false)->required(),
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        $branch = Branch::query()->findOrFail($this->branch);
        $state = $this->form->getState();

        foreach (self::KEYS as $key) {
            $value = $state[$key] ?? null;
            $value = match ($key) {
                'enabled' => (bool) $value,
                'hours' => array_values(array_map(fn ($h) => ['days' => array_map(intval(...), (array) ($h['days'] ?? [])), 'from' => substr((string) $h['from'], 0, 5), 'until' => substr((string) $h['until'], 0, 5)], (array) $value)),
                default => (int) $value,
            };
            app(TenantSettings::class)->set('reservations.'.$key, $value, $branch);
        }

        activity('settings')->causedBy(auth()->user())->event('reservations.settings')->withProperties(['branch_id' => $branch->id])->log('Reservation settings saved');
        Notification::make()->success()->title(__('Saved'))->send();
    }
}
