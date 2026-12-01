<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Enums\DiningTableStatus;
use App\Filament\Restaurant\Resources\WaitlistResource\ManageWaitlist;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\DiningTable;
use App\Models\WaitlistEntry;
use App\Support\Notifications\NotificationHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Walk-ins waiting for a table: quote a wait, tell them it is ready, seat them. */
class WaitlistResource extends RestaurantResource
{
    protected static ?string $model = WaitlistEntry::class;

    protected static string $permission = 'waitlist';

    protected static ?string $module = 'reservations';

    protected static ?string $slug = 'waitlist';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-hourglass';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 31;

    public static function getModelLabel(): string
    {
        return __('waiting party');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Waitlist');
    }

    /** @return array<string, string> */
    public static function statuses(): array
    {
        return ['waiting' => __('Waiting'), 'notified' => __('Told table is ready'), 'seated' => __('Seated'), 'left' => __('Left')];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            FloorResource::branchField(),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(80),
            TextInput::make('phone')->label(__('Phone'))->tel()->maxLength(32),
            TextInput::make('party_size')->label(__('People'))->integer()->minValue(1)->required()->default(2),
            TextInput::make('quoted_minutes')->label(__('Quoted wait (minutes)'))->integer()->minValue(0)->default(15),
            TextInput::make('notes')->label(__('Notes'))->maxLength(200),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at')
            ->poll('20s')
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'diningTable']))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->description(fn (WaitlistEntry $w): ?string => $w->phone),
                TextColumn::make('party_size')->label(__('People'))->numeric(),
                TextColumn::make('waited')->label(__('Waiting'))->state(fn (WaitlistEntry $w): string => trans_choice(':count min|:count min', (int) $w->created_at->diffInMinutes(now()), ['count' => (int) $w->created_at->diffInMinutes(now())]))
                    ->description(fn (WaitlistEntry $w): ?string => $w->quoted_minutes !== null ? __('Quoted :n min', ['n' => $w->quoted_minutes]) : null),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state): string => static::statuses()[$state] ?? $state)
                    ->color(fn (string $state): string => ['notified' => 'info', 'seated' => 'success', 'left' => 'gray'][$state] ?? 'warning'),
                TextColumn::make('diningTable.name')->label(__('Table'))->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->label(__('Status'))->options(static::statuses())->default('waiting')])
            ->recordActions([
                Action::make('notify')->label(__('Table ready'))->icon('lucide-bell-ring')
                    ->visible(fn (WaitlistEntry $w): bool => $w->status === 'waiting' && static::allowed('update'))
                    ->action(function (WaitlistEntry $w): void {
                        $w->forceFill(['status' => 'notified', 'notified_at' => now()])->save();
                        $sent = $w->phone !== null && app(NotificationHub::class)->text($w->phone, __('Your table at :name is ready. Please come to the front.', ['name' => tenant()->name ?? '']));
                        Notification::make()->success()->title($sent ? __('Guest texted') : __('Marked as told'))->body($sent ? null : __('No phone number or no text service set up. Call or wave them over.'))->send();
                    }),
                Action::make('seat')->label(__('Seat'))->icon('lucide-armchair')
                    ->visible(fn (WaitlistEntry $w): bool => in_array($w->status, ['waiting', 'notified'], true) && static::allowed('update'))
                    ->schema(fn (WaitlistEntry $w): array => [Select::make('dining_table_id')->label(__('Table'))->required()->native()
                        ->options(DiningTable::query()->where('branch_id', $w->branch_id)->where('status', DiningTableStatus::Available)->where('seats', '>=', $w->party_size)->orderBy('sort')->pluck('name', 'id')->all())])
                    ->action(function (WaitlistEntry $w, array $data): void {
                        $w->forceFill(['status' => 'seated', 'seated_at' => now(), 'dining_table_id' => $data['dining_table_id']])->save();
                        DiningTable::query()->whereKey($data['dining_table_id'])->update(['status' => DiningTableStatus::Occupied]);
                    }),
                Action::make('left')->label(__('Left'))->icon('lucide-door-open')->color('gray')
                    ->visible(fn (WaitlistEntry $w): bool => in_array($w->status, ['waiting', 'notified'], true) && static::allowed('update'))
                    ->action(fn (WaitlistEntry $w) => $w->forceFill(['status' => 'left'])->save()),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWaitlist::route('/')];
    }
}
