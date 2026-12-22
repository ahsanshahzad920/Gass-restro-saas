<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\Hr\PaymentBatchResource\ManagePaymentBatches;
use App\Models\Hr\PaymentBatch;
use BackedEnum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Settlement history: wage batches paid to employees and liability (tax/SS) remittances. */
class PaymentBatchResource extends HrResource
{
    protected static ?string $model = PaymentBatch::class;

    protected static string $permission = 'hrms.payroll';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'view', 'view' => 'view'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-landmark';

    protected static ?int $navigationSort = 58;

    public static function getModelLabel(): string
    {
        return __('settlement');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Settlements');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('kind')->label(__('Kind'))->badge()
                    ->color(fn (string $state): string => $state === 'wages' ? 'success' : 'info'),
                TextColumn::make('method')->label(__('Method'))->badge()->color('gray'),
                TextColumn::make('reference')->label(__('Reference'))->placeholder('—'),
                Money::column('total_minor', 'Total'),
                TextColumn::make('paid_at')->label(__('Paid'))->dateTime(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePaymentBatches::route('/')];
    }
}
