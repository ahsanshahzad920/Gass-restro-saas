<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\Hr\PayslipResource\ManagePayslips;
use App\Models\Hr\Payslip;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PayslipResource extends HrResource
{
    protected static ?string $model = Payslip::class;

    protected static string $permission = 'hrms.payroll';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'view', 'view' => 'view'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-file-text';

    protected static ?int $navigationSort = 57;

    public static function getModelLabel(): string
    {
        return __('payslip');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Payslips');
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = static::visibleBranchIds();

        return $ids === null ? parent::getEloquentQuery()
            : parent::getEloquentQuery()->whereHas('employee', fn (Builder $q) => $q->whereIn('branch_id', $ids));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee', 'run.period']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('run.period.name')->label(__('Period'))->searchable(),
                TextColumn::make('employee.name')->label(__('Employee'))->searchable(),
                Money::column('gross_minor', 'Gross'),
                Money::column('tax_minor', 'Tax'),
                Money::column('ss_employee_minor', 'Social security'),
                Money::column('net_minor', 'Net'),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->color(fn (string $state): string => match ($state) {'paid' => 'success', 'approved' => 'info', default => 'gray'}),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()
                    ->options(['draft' => __('Draft'), 'calculated' => __('Calculated'), 'approved' => __('Approved'), 'paid' => __('Paid')]),
            ], layout: FiltersLayout::AboveContent)
            ->recordActions([
                // Printable payslip (browser print → PDF, with the tenant name as the header).
                Action::make('payslip')->label(__('Payslip'))->icon('lucide-file-text')->modalSubmitAction(false)
                    ->modalContent(fn (Payslip $r): \Illuminate\Contracts\Support\Htmlable => new \Illuminate\Support\HtmlString(
                        view('filament.restaurant.hr.payslip', ['payslip' => $r->load(['lines', 'employee', 'run.period'])])->render(),
                    )),
                // Email the payslip to the employee (reuses the app's mail transport).
                Action::make('email')->label(__('Email'))->icon('lucide-mail')
                    ->visible(fn (): bool => auth()->user()?->can('hrms.payroll.export') ?? false)
                    ->requiresConfirmation()
                    ->action(function (Payslip $r): void {
                        $email = $r->employee?->email;
                        if (blank($email)) {
                            Notification::make()->danger()->title(__('This employee has no email address.'))->send();

                            return;
                        }
                        $html = view('filament.restaurant.hr.payslip', ['payslip' => $r->load(['lines', 'employee', 'run.period'])])->render();
                        \Illuminate\Support\Facades\Mail::html($html, fn ($message) => $message->to($email)->subject(__('Your payslip')));
                        Notification::make()->success()->title(__('Payslip emailed'))->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayslips::route('/')];
    }
}
