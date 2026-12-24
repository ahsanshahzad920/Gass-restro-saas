<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Enums\DiningTableStatus;
use App\Enums\ReservationStatus;
use App\Filament\Restaurant\Resources\ReservationResource\ManageReservations;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\TableBlock;
use App\Support\Branches\BusinessDay;
use App\Support\Settings\TenantSettings;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class ReservationResource extends RestaurantResource
{
    protected static ?string $model = Reservation::class;

    protected static string $permission = 'reservations';

    protected static ?string $module = 'reservations';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-calendar-clock';

    protected static string|UnitEnum|null $navigationGroup = 'Today';

    protected static ?int $navigationSort = 60;

    public static function getModelLabel(): string
    {
        return __('reservation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Reservations');
    }

    /** @return array<string, string> */
    public static function statuses(): array
    {
        return collect(ReservationStatus::cases())->mapWithKeys(fn ($s) => [$s->value => __(ucfirst(str_replace('_', ' ', $s->value)))])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            FloorResource::branchField()->live(),
            DateTimePicker::make('starts_at')->label(__('Arrives'))->seconds(false)->required()->live(),
            TextInput::make('party_size')->label(__('People'))->integer()->minValue(1)->required()->default(2),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(80),
            TextInput::make('phone')->label(__('Phone'))->tel()->required()->maxLength(32),
            TextInput::make('email')->label(__('Email'))->email(),
            Select::make('dining_table_id')->label(__('Table'))->native()->placeholder(__('Choose later'))
                ->options(fn (Get $get): array => DiningTable::query()->where('branch_id', $get('branch_id'))->where('is_active', true)->orderBy('sort')->get()
                    ->mapWithKeys(fn ($t) => [$t->id => $t->name.' · '.trans_choice(':count seat|:count seats', $t->seats, ['count' => $t->seats])])->all()),
            Select::make('status')->label(__('Status'))->options(static::statuses())->default(ReservationStatus::Confirmed->value)->required()->native(),
            DateTimePicker::make('ends_at')->label(__('Leaves'))->seconds(false)->after('starts_at')
                ->helperText(__('Empty uses the branch\'s default booking length.')),
            Textarea::make('notes')->label(__('Notes'))->rows(2)->maxLength(500)->columnSpanFull(),
        ]);
    }

    /**
     * Fills the end time and refuses a table that is already held for that time.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data, ?Reservation $record = null): array
    {
        $branch = Branch::query()->findOrFail($data['branch_id']);
        $starts = CarbonImmutable::parse($data['starts_at']);
        $data['ends_at'] ??= $starts->addMinutes((int) app(TenantSettings::class)->get('reservations.duration', $branch))->toDateTimeString();
        $max = (int) app(TenantSettings::class)->get('reservations.max_party', $branch);
        $settings = app(TenantSettings::class);
        $local = $starts->setTimezone(BusinessDay::timezone($branch));

        if (! (bool) $settings->get('reservations.enabled', $branch)) {
            throw ValidationException::withMessages(['branch_id' => __('This branch is not taking reservations.')]);
        }

        $slot = max(1, (int) $settings->get('reservations.slot_minutes', $branch));
        if (((int) $local->format('G') * 60 + (int) $local->format('i')) % $slot !== 0) {
            throw ValidationException::withMessages(['starts_at' => __('Bookings start every :n minutes.', ['n' => $slot])]);
        }

        $hours = (array) $settings->get('reservations.hours', $branch);
        $time = $local->format('H:i');
        if ($hours !== [] && ! collect($hours)->contains(fn ($h) => in_array($local->isoWeekday(), (array) ($h['days'] ?? []), true) && $time >= ($h['from'] ?? '00:00') && $time <= ($h['until'] ?? '23:59'))) {
            throw ValidationException::withMessages(['starts_at' => __('That time is outside booking hours.')]);
        }

        if ((int) $data['party_size'] > $max) {
            throw ValidationException::withMessages(['party_size' => __('Parties of more than :max need a call to the restaurant.', ['max' => $max])]);
        }

        // A past booking can't be Pending/Confirmed — it already happened; record it as Completed or No-show.
        $status = (string) ($data['status'] ?? 'pending');
        if ($starts->isPast() && in_array($status, ['pending', 'confirmed'], true)) {
            throw ValidationException::withMessages(['starts_at' => __('This time is in the past — record it as Completed or No-show, not :status.', ['status' => __($status)])]);
        }

        if (! empty($data['dining_table_id'])) {
            $conflict = TableBlock::query()->where('dining_table_id', $data['dining_table_id'])
                ->overlapping($starts, CarbonImmutable::parse($data['ends_at']))
                ->where(fn ($q) => $q->whereNull('reservation_id')->orWhere('reservation_id', '!=', $record->id ?? 0))
                ->with('reservation')->first();
            if ($conflict !== null) {
                $tz = BusinessDay::timezone($branch);
                $name = DiningTable::query()->whereKey($data['dining_table_id'])->value('name') ?? __('That table');
                $by = $conflict->reservation?->customer_name;
                throw ValidationException::withMessages(['dining_table_id' => __(':table is booked :from–:until:by', [
                    'table' => $name,
                    'from' => CarbonImmutable::parse($conflict->starts_at)->setTimezone($tz)->format('H:i'),
                    'until' => CarbonImmutable::parse($conflict->ends_at)->setTimezone($tz)->format('H:i'),
                    'by' => $by ? ' '.__('by :name', ['name' => $by]) : '',
                ])]);
            }
        }

        return $data;
    }

    /**
     * Wraps prepare() for the Create/Edit modals: its ValidationException keys don't map to the action
     * modal's nested field path, so Filament couldn't show them and the modal sat there silently. We
     * surface the first message as a danger toast and halt the save.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function guarded(array $data, ?Reservation $record = null): array
    {
        try {
            return static::prepare($data, $record);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();

            throw new \Filament\Support\Exceptions\Halt;
        }
    }

    public static function table(Table $table): Table
    {
        $move = fn (string $name, string $label, string $icon, ReservationStatus $to, array $from) => Action::make($name)->label(__($label))->icon($icon)
            ->visible(fn (Reservation $r): bool => static::allowed('update') && in_array($r->status, $from, true))
            ->action(function (Reservation $r) use ($to): void {
                $r->forceFill(['status' => $to])->save();
                if ($to === ReservationStatus::Seated && $r->dining_table_id) {
                    DiningTable::query()->whereKey($r->dining_table_id)->update(['status' => DiningTableStatus::Occupied]);
                }
            });

        return $table
            ->defaultSort('starts_at')
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'diningTable']))
            ->columns([
                TextColumn::make('starts_at')->label(__('Arrives'))->dateTime()->sortable(),
                TextColumn::make('name')->label(__('Name'))->searchable()->description(fn (Reservation $r): string => $r->phone),
                TextColumn::make('party_size')->label(__('People'))->numeric(),
                TextColumn::make('diningTable.name')->label(__('Table'))->placeholder('—'),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (ReservationStatus $state): string => static::statuses()[$state->value])
                    ->color(fn (ReservationStatus $state): string => match ($state) {
                        ReservationStatus::Confirmed => 'info', ReservationStatus::Seated => 'warning', ReservationStatus::Completed => 'success',
                        ReservationStatus::Canceled, ReservationStatus::NoShow => 'danger', default => 'gray',
                    }),
                TextColumn::make('branch.name')->label(__('Branch'))->toggleable(),
            ])
            ->filters([
                // Default to "Upcoming" (a visible, removable chip) instead of a hidden Day=today that made
                // a booking created for tomorrow vanish. A specific day is still a separate, opt-in filter.
                SelectFilter::make('period')->label(__('When'))->default('upcoming')
                    ->options(['upcoming' => __('Upcoming'), 'today' => __('Today'), 'past' => __('Past'), 'all' => __('All')])
                    ->query(function (Builder $query, array $data): Builder {
                        $start = CarbonImmutable::now(tenant()?->timezone ?? config('app.timezone'))->startOfDay()->utc();

                        // Fall back to 'all', not 'upcoming': when a saved "All" state comes back empty on
                        // reload, hardcoding 'upcoming' here silently re-filtered the table (and showed "No
                        // results") while the dropdown still read "All". The 'upcoming' default is applied by
                        // the filter itself on a fresh load, so it only needs to win when there's no state.
                        return match ($data['value'] ?? 'all') {
                            'upcoming' => $query->where('starts_at', '>=', $start),
                            'today' => $query->whereBetween('starts_at', [$start, $start->addDay()]),
                            'past' => $query->where('starts_at', '<', $start),
                            default => $query,
                        };
                    }),
                Filter::make('day')->label(__('Day'))->schema([DatePicker::make('on')->label(__('Day'))])
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['on'] ?? null, fn (Builder $q, $d) => $q->whereDate('starts_at', $d))),
                SelectFilter::make('status')->label(__('Status'))->options(static::statuses())->multiple(),
                SelectFilter::make('branch_id')->label(__('Branch'))->relationship('branch', 'name'),
            ])
            ->recordActions([
                $move('confirm', 'Confirm', 'lucide-check', ReservationStatus::Confirmed, [ReservationStatus::Pending]),
                $move('seat', 'Seat', 'lucide-armchair', ReservationStatus::Seated, [ReservationStatus::Pending, ReservationStatus::Confirmed]),
                ActionGroup::make([
                    $move('complete', 'Finished', 'lucide-check-check', ReservationStatus::Completed, [ReservationStatus::Seated]),
                    $move('noShow', 'No-show', 'lucide-user-x', ReservationStatus::NoShow, [ReservationStatus::Pending, ReservationStatus::Confirmed]),
                    $move('cancel', 'Cancel', 'lucide-x-circle', ReservationStatus::Canceled, [ReservationStatus::Pending, ReservationStatus::Confirmed]),
                    EditAction::make()->visible(fn (): bool => static::allowed('update'))->color('gray')->mutateDataUsing(fn (array $data, Reservation $record): array => static::guarded($data, $record)),
                    DeleteAction::make()->visible(fn (): bool => static::allowed('delete')),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageReservations::route('/')];
    }
}
