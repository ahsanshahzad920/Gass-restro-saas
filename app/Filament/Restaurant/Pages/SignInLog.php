<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Models\AuthLog;
use App\Models\Membership;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Sign-ins of people who work here. Accounts are shared across restaurants, so other restaurants they work at see the same entries. */
class SignInLog extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-log-in';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'sign-ins';

    protected string $view = 'filament.restaurant.table-page';

    public static function getNavigationLabel(): string
    {
        return __('Sign-in log');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('logins.view') ?? false;
    }

    /** @return Builder<Membership> */
    private function memberIds(): Builder
    {
        return Membership::query()->select('user_id');
    }

    public function table(Table $table): Table
    {
        $labels = [
            'login' => __('Signed in'), 'failed' => __('Wrong password'), 'logout' => __('Signed out'),
            'two_factor_passed' => __('Two-factor passed'), 'two_factor_failed' => __('Two-factor failed'), 'lockout' => __('Locked out'),
        ];

        return $table
            ->query(fn (): Builder => AuthLog::query()->with('user')->whereIn('user_id', $this->memberIds()))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->dateTime()->sortable(),
                TextColumn::make('user.name')->label(__('Who'))->description(fn (AuthLog $r): ?string => $r->email),
                TextColumn::make('event')->label(__('What'))->badge()
                    ->formatStateUsing(fn (string $state): string => $labels[$state] ?? $state)
                    ->color(fn (string $state): string => in_array($state, ['failed', 'two_factor_failed', 'lockout'], true) ? 'danger' : 'gray'),
                TextColumn::make('ip')->label(__('IP address')),
                TextColumn::make('device')->label(__('Device'))->limit(50)->tooltip(fn (AuthLog $r): ?string => $r->device),
            ])
            ->filters([
                SelectFilter::make('event')->label(__('What'))->options($labels),
                SelectFilter::make('user_id')->label(__('Who'))->searchable()
                    ->options(fn (): array => User::query()->whereIn('id', $this->memberIds())->orderBy('name')->pluck('name', 'id')->all()),
                Filter::make('dates')->schema([DatePicker::make('from')->label(__('From')), DatePicker::make('until')->label(__('Until'))])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
            ]);
    }
}
