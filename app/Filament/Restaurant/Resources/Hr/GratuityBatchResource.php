<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\FloorResource;
use App\Filament\Restaurant\Resources\Hr\GratuityBatchResource\ManageGratuityBatches;
use App\Models\Hr\GratuityBatch;
use App\Support\Hr\Gratuities;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Collect POS tips for a period, preview the split, approve (feeds payroll) and mark distributed. */
class GratuityBatchResource extends HrResource
{
    protected static ?string $model = GratuityBatch::class;

    protected static string $permission = 'hrms.gratuity';

    /** @var array<string, string> Listing is "view"; creating a batch is "manage". */
    protected static array $abilities = ['viewAny' => 'view', 'view' => 'view', 'create' => 'manage', 'update' => 'manage', 'delete' => 'manage', 'restore' => 'view', 'export' => 'view'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-hand-coins';

    protected static ?int $navigationSort = 61;

    public static function getModelLabel(): string
    {
        return __('gratuity batch');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Gratuity batches');
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopeToBranches(parent::getEloquentQuery());
    }

    private static function canDistribute(): bool
    {
        return auth()->user()?->can('hrms.gratuity.distribute') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            FloorResource::branchField(),
            Select::make('gratuity_policy_id')->label(__('Policy'))->native()->relationship('policy', 'name'),
            DatePicker::make('start_date')->label(__('From'))->native(false)->required(),
            DatePicker::make('end_date')->label(__('To'))->native(false)->required()->afterOrEqual('start_date'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('branch')->withSum('shares', 'amount_minor'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                TextColumn::make('start_date')->label(__('From'))->date(),
                TextColumn::make('end_date')->label(__('To'))->date(),
                Money::column('collected_minor', 'Collected'),
                TextColumn::make('shares_sum_amount_minor')->label(__('Distributed'))->formatStateUsing(fn ($state): string => Money::format((int) $state)),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->color(fn (string $state): string => match ($state) {'approved', 'distributed' => 'success', 'previewed' => 'info', default => 'gray'}),
            ])
            ->recordActions([
                Action::make('preview')->label(__('Preview split'))->icon('lucide-eye')->color('info')
                    ->visible(fn (GratuityBatch $r): bool => in_array($r->status, ['collected', 'previewed'], true) && static::canDistribute())
                    ->action(function (GratuityBatch $r): void {
                        $shares = app(Gratuities::class)->preview($r);
                        Notification::make()->success()->title(__(':n shares previewed', ['n' => $shares->count()]))->send();
                    }),
                Action::make('approve')->label(__('Approve'))->icon('lucide-check')->color('success')
                    ->visible(fn (GratuityBatch $r): bool => in_array($r->status, ['collected', 'previewed'], true) && static::canDistribute())
                    ->requiresConfirmation()
                    ->action(function (GratuityBatch $r): void {
                        app(Gratuities::class)->approve($r);
                        Notification::make()->success()->title(__('Approved — now feeds payroll'))->send();
                    }),
                Action::make('distribute')->label(__('Mark distributed'))->icon('lucide-hand-coins')->color('success')
                    ->visible(fn (GratuityBatch $r): bool => $r->status === 'approved' && static::canDistribute())
                    ->requiresConfirmation()
                    ->action(function (GratuityBatch $r): void {
                        app(Gratuities::class)->markDistributed($r);
                        Notification::make()->success()->title(__('Marked distributed'))->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGratuityBatches::route('/')];
    }
}
