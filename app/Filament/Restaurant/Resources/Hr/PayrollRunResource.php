<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\Hr\PayrollRunResource\ManagePayrollRuns;
use App\Models\Hr\PayrollRun;
use App\Support\Hr\PayrollService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PayrollRunResource extends HrResource
{
    protected static ?string $model = PayrollRun::class;

    protected static string $permission = 'hrms.payroll';

    /** @var array<string, string> Listing is "view"; creating a run is "run". */
    protected static array $abilities = ['viewAny' => 'view', 'view' => 'view', 'create' => 'run', 'update' => 'run', 'delete' => 'run', 'restore' => 'view', 'export' => 'export'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-calculator';

    protected static ?int $navigationSort = 56;

    public static function getModelLabel(): string
    {
        return __('payroll run');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Payroll runs');
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopeToBranches(parent::getEloquentQuery());
    }

    private static function permits(string $ability): bool
    {
        return auth()->user()?->can('hrms.payroll.'.$ability) ?? false;
    }

    /** A plain summary for confirmation dialogs, e.g. "November 2026 · Fitzroy: 7 payslips, net $28,226.60". */
    public static function summaryLine(PayrollRun $r): string
    {
        $count = (int) ($r->payslips_count ?? $r->payslips()->count());
        $net = (int) ($r->payslips_sum_net_minor ?? $r->payslips()->sum('net_minor'));

        return ($r->period?->name ?? __('this run')).' · '.($r->branch?->name ?? '')
            .': '.trans_choice(':count payslip|:count payslips', $count, ['count' => $count])
            .', '.__('net :amount', ['amount' => Money::format($net)]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('payroll_period_id')->label(__('Period'))->native()->required()->relationship('period', 'name')->live()
                ->afterStateUpdated(fn (Get $get, $state, callable $set) => $set('branch_id', \App\Models\Hr\PayrollPeriod::query()->whereKey($state)->value('branch_id'))),
            Select::make('branch_id')->label(__('Branch'))->native()->required()->relationship('branch', 'name'),
            Select::make('department_id')->label(__('Department (optional)'))->native()->relationship('department', 'name'),
            Textarea::make('notes')->label(__('Notes'))->maxLength(255)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['period', 'branch'])->withCount('payslips')
                ->withSum('payslips', 'net_minor')->withSum('payslips', 'gross_minor')->withSum('payslips', 'employer_cost_minor'))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (PayrollRun $r): string => PayrollRunResource\ViewPayrollRun::getUrl([$r]))
            ->columns([
                TextColumn::make('period.name')->label(__('Period'))->searchable(),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                TextColumn::make('payslips_count')->label(__('Payslips'))->numeric(),
                TextColumn::make('payslips_sum_gross_minor')->label(__('Gross'))->formatStateUsing(fn ($state): string => Money::format((int) $state)),
                TextColumn::make('payslips_sum_net_minor')->label(__('Net'))->formatStateUsing(fn ($state): string => Money::format((int) $state)),
                TextColumn::make('payslips_sum_employer_cost_minor')->label(__('Employer cost'))->formatStateUsing(fn ($state): string => Money::format((int) $state)),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->color(fn (string $state): string => match ($state) {'paid' => 'success', 'locked', 'approved' => 'info', 'cancelled' => 'danger', default => 'gray'}),
            ])
            ->recordActions([
                Action::make('calculate')->label(__('Calculate'))->icon('lucide-calculator')->color('primary')
                    ->visible(fn (PayrollRun $r): bool => in_array($r->status, ['draft', 'calculated'], true) && static::permits('run'))
                    ->requiresConfirmation()->modalHeading(__('Recalculate payslips'))
                    ->modalDescription(fn (PayrollRun $r): string => __('Recalculate :summary. This replaces the current payslips.', ['summary' => static::summaryLine($r)]))
                    ->action(fn (PayrollRun $r) => static::run(fn () => app(PayrollService::class)->generate($r), __('Payslips calculated'))),
                Action::make('approve')->label(__('Approve'))->icon('lucide-check')->color('primary')
                    ->visible(fn (PayrollRun $r): bool => $r->status === 'calculated' && static::permits('approve'))
                    ->requiresConfirmation()->modalHeading(__('Approve payroll'))
                    ->modalDescription(fn (PayrollRun $r): string => __('Approve :summary?', ['summary' => static::summaryLine($r)]))
                    ->action(fn (PayrollRun $r) => static::run(fn () => app(PayrollService::class)->approve($r), __('Approved'))),
                Action::make('lock')->label(__('Lock'))->icon('lucide-lock')->color('warning')
                    ->visible(fn (PayrollRun $r): bool => $r->status === 'approved' && static::permits('lock'))
                    ->requiresConfirmation()->modalHeading(__('Lock payroll'))
                    ->modalDescription(fn (PayrollRun $r): string => __('Lock :summary? Locked payslips can no longer be edited, only paid.', ['summary' => static::summaryLine($r)]))
                    ->action(fn (PayrollRun $r) => static::run(fn () => app(PayrollService::class)->lock($r), __('Locked'))),
                Action::make('pay')->label(__('Pay'))->icon('lucide-banknote')->color('primary')
                    ->visible(fn (PayrollRun $r): bool => $r->status === 'locked' && static::permits('pay'))
                    ->modalHeading(__('Pay payroll'))
                    ->modalDescription(fn (PayrollRun $r): string => __('Pay :summary.', ['summary' => static::summaryLine($r)]))
                    ->schema([Select::make('method')->label(__('Method'))->native()->default('bank')->options(['bank' => __('Bank transfer'), 'cash' => __('Cash')]), TextInput::make('reference')->label(__('Reference'))->maxLength(96)])
                    ->action(fn (PayrollRun $r, array $data) => static::run(fn () => app(PayrollService::class)->pay($r, $data['method'], $data['reference'] ?? null), __('Paid'))),
                Action::make('cancel')->label(__('Cancel'))->icon('lucide-ban')->color('danger')
                    ->visible(fn (PayrollRun $r): bool => ! in_array($r->status, ['locked', 'paid', 'cancelled'], true) && static::permits('run'))
                    ->requiresConfirmation()->modalHeading(__('Cancel payroll run'))
                    ->modalDescription(fn (PayrollRun $r): string => __('Cancel :summary? This cannot be undone.', ['summary' => static::summaryLine($r)]))
                    ->schema([Textarea::make('reason')->label(__('Reason'))->maxLength(255)])
                    ->action(fn (PayrollRun $r, array $data) => static::run(fn () => app(PayrollService::class)->cancel($r, $data['reason'] ?? null), __('Cancelled'))),
                DeleteAction::make()->visible(fn (PayrollRun $r): bool => $r->status === 'draft'),
            ]);
    }

    private static function run(callable $fn, string $title): void
    {
        try {
            $fn();
            Notification::make()->success()->title($title)->send();
        } catch (\Illuminate\Validation\ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePayrollRuns::route('/'),
            'view' => PayrollRunResource\ViewPayrollRun::route('/{record}'),
        ];
    }

    /** Shared with the detail page: whether the viewer may run a given payroll ability. */
    public static function mayDo(string $ability): bool
    {
        return static::permits($ability);
    }
}
