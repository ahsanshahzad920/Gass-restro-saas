<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Actions\Pos\RegisterSessions;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\PosSessionResource\ManagePosSessions;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\PosSession;
use App\Models\Register;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Register sessions with their Z report: float, takings, cash in and out, counted cash and difference. */
class PosSessionResource extends RestaurantResource
{
    protected static ?string $model = PosSession::class;

    protected static string $permission = 'registers';

    protected static ?string $module = 'pos';

    protected static ?string $slug = 'register-sessions';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-history';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 21;

    public static function getModelLabel(): string
    {
        return __('register session');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Register sessions');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('opened_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'openedBy', 'closedBy'])->whereNotNull('register_id'))
            ->columns([
                TextColumn::make('register_id')->label(__('Register'))->formatStateUsing(fn ($state): string => (string) Register::withTrashed()->whereKey($state)->value('name')),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                TextColumn::make('openedBy.name')->label(__('Opened by')),
                TextColumn::make('opened_at')->label(__('Opened'))->dateTime(),
                TextColumn::make('closed_at')->label(__('Closed'))->dateTime()->placeholder(__('Still open')),
                Money::column('opening_float_minor', 'Float'),
                Money::column('expected_cash_minor', 'Expected'),
                Money::column('counted_cash_minor', 'Counted'),
                TextColumn::make('variance_minor')->label(__('Difference'))->alignEnd()
                    ->formatStateUsing(fn ($state): string => Money::format($state === null ? null : (int) $state))
                    ->color(fn ($state): ?string => $state === null || (int) $state === 0 ? null : ((int) $state < 0 ? 'danger' : 'warning')),
            ])
            ->filters([SelectFilter::make('branch_id')->label(__('Branch'))->relationship('branch', 'name')])
            ->recordActions([
                Action::make('zReport')->label(__('Report'))->icon('lucide-file-text')->modalSubmitAction(false)
                    ->modalContent(fn (PosSession $r): HtmlString => new HtmlString(view('filament.restaurant.register-report', [
                        'report' => app(RegisterSessions::class)->report($r), 'session' => $r,
                    ])->render())),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePosSessions::route('/')];
    }
}
