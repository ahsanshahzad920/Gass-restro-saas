<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\LeaveBalanceResource\ManageLeaveBalances;
use App\Models\Hr\LeaveBalance;
use App\Support\Hr\Balances;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Leave balances (read-only); balances change only through a permissioned adjustment (a transaction). */
class LeaveBalanceResource extends HrResource
{
    protected static ?string $model = LeaveBalance::class;

    protected static string $permission = 'hrms.leave';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'view', 'view' => 'view'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-wallet';

    protected static ?int $navigationSort = 44;

    public static function getModelLabel(): string
    {
        return __('leave balance');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Leave balances');
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = static::visibleBranchIds();

        return $ids === null ? parent::getEloquentQuery()
            : parent::getEloquentQuery()->whereHas('employee', fn (Builder $q) => $q->whereIn('branch_id', $ids));
    }

    protected static function canAdjust(): bool
    {
        return auth()->user()?->can('hrms.leave.adjust_balances') ?? false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee', 'leaveType']))
            ->defaultSort('year', 'desc')
            ->columns([
                TextColumn::make('employee.name')->label(__('Employee'))->searchable(),
                TextColumn::make('leaveType.name')->label(__('Leave type')),
                TextColumn::make('year')->label(__('Year')),
                TextColumn::make('balance_days')->label(__('Balance (days)'))->badge()
                    ->color(fn ($state): string => (float) $state < 0 ? 'danger' : 'success'),
            ])
            ->recordActions([
                Action::make('adjust')->label(__('Adjust'))->icon('lucide-pencil')->color('warning')
                    ->visible(fn (): bool => static::canAdjust())
                    ->schema([
                        TextInput::make('days')->label(__('Change (days, + or -)'))->numeric()->required(),
                        Textarea::make('note')->label(__('Reason'))->required()->maxLength(255),
                    ])
                    ->action(function (LeaveBalance $record, array $data): void {
                        app(Balances::class)->apply($record->employee, $record->leaveType, (int) $record->year, 'adjustment', (float) $data['days'], $data['note'], auth()->user());
                        Notification::make()->success()->title(__('Balance adjusted'))->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeaveBalances::route('/')];
    }
}
