<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\PayrollRunResource;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\Hr\PayrollRunResource;
use App\Models\Hr\PayrollRun;
use App\Support\Hr\HrStateMachine;
use App\Support\Hr\PayrollService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The payroll run detail: summary, payslips, state actions (recalculate/approve/lock/pay), exports and history. */
class ViewPayrollRun extends ViewRecord
{
    protected static string $resource = PayrollRunResource::class;

    protected string $view = 'filament.restaurant.hr.payroll-run';

    public function getTitle(): string
    {
        $this->record->loadMissing(['period', 'branch']);

        return trim(($this->record->period?->name ?? __('Payroll run')).' · '.($this->record->branch?->name ?? ''));
    }

    /** @return Collection<int, \App\Models\Hr\Payslip> */
    public function payslips(): Collection
    {
        return $this->record->payslips()->with(['employee', 'lines', 'run.period'])->get();
    }

    /** @return Collection<int, \App\Models\Hr\Transition> */
    public function history(): Collection
    {
        return HrStateMachine::history($this->record)->load('user');
    }

    /** Totals across the run's payslips. */
    public function totals(): array
    {
        $p = $this->payslips();

        return [
            'count' => $p->count(),
            'gross' => (int) $p->sum('gross_minor'),
            'deductions' => (int) ($p->sum('tax_minor') + $p->sum('ss_employee_minor') + $p->sum('deductions_minor')),
            'net' => (int) $p->sum('net_minor'),
            'employer' => (int) $p->sum('employer_cost_minor'),
        ];
    }

    private function status(): string
    {
        return (string) $this->record->status;
    }

    private function act(callable $fn, string $title): void
    {
        try {
            $fn();
            Notification::make()->success()->title($title)->send();
        } catch (\Illuminate\Validation\ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
        }
    }

    /** A plain summary line for the confirmation dialogs, e.g. "November 2026 · Fitzroy: 7 payslips, net $28,226.60". */
    private function summaryLine(): string
    {
        $t = $this->totals();

        return ($this->record->period?->name ?? __('this run')).' · '.($this->record->branch?->name ?? '')
            .': '.trans_choice(':count payslip|:count payslips', $t['count'], ['count' => $t['count']])
            .', '.__('net :amount', ['amount' => Money::format($t['net'])]);
    }

    protected function getHeaderActions(): array
    {
        $run = fn (): PayrollRun => $this->record;

        return [
            Action::make('calculate')->label(__('Recalculate'))->icon('lucide-calculator')->color('primary')
                ->visible(fn (): bool => in_array($this->status(), ['draft', 'calculated'], true) && PayrollRunResource::mayDo('run'))
                ->requiresConfirmation()->modalHeading(__('Recalculate payslips'))
                ->modalDescription(fn (): string => __('Recalculate :summary. This replaces the current payslips.', ['summary' => $this->summaryLine()]))
                ->action(fn () => $this->act(fn () => app(PayrollService::class)->generate($run()), __('Payslips calculated'))),

            Action::make('approve')->label(__('Approve'))->icon('lucide-check')->color('primary')
                ->visible(fn (): bool => $this->status() === 'calculated' && PayrollRunResource::mayDo('approve'))
                ->requiresConfirmation()->modalHeading(__('Approve payroll'))
                ->modalDescription(fn (): string => __('Approve :summary?', ['summary' => $this->summaryLine()]))
                ->action(fn () => $this->act(fn () => app(PayrollService::class)->approve($run()), __('Approved'))),

            Action::make('lock')->label(__('Lock'))->icon('lucide-lock')->color('warning')
                ->visible(fn (): bool => $this->status() === 'approved' && PayrollRunResource::mayDo('lock'))
                ->requiresConfirmation()->modalHeading(__('Lock payroll'))
                ->modalDescription(fn (): string => __('Lock :summary? Locked payslips can no longer be edited, only paid.', ['summary' => $this->summaryLine()]))
                ->action(fn () => $this->act(fn () => app(PayrollService::class)->lock($run()), __('Locked'))),

            Action::make('pay')->label(__('Pay'))->icon('lucide-banknote')->color('primary')
                ->visible(fn (): bool => $this->status() === 'locked' && PayrollRunResource::mayDo('pay'))
                ->modalHeading(__('Pay payroll'))
                ->schema([
                    Placeholder::make('total')->label(__('Total to pay'))->content(fn (): string => Money::format($this->totals()['net'])),
                    DatePicker::make('paid_on')->label(__('Payment date'))->native(false)->default(now())->required(),
                    Select::make('method')->label(__('Method'))->native()->default('bank')->options(['bank' => __('Bank transfer'), 'cash' => __('Cash')]),
                    TextInput::make('reference')->label(__('Reference'))->maxLength(96),
                ])
                ->action(fn (array $data) => $this->act(fn () => app(PayrollService::class)->pay($run(), $data['method'], $data['reference'] ?? null, $data['paid_on'] ?? null), __('Paid'))),

            Action::make('cancel')->label(__('Cancel run'))->icon('lucide-ban')->color('danger')
                ->visible(fn (): bool => ! in_array($this->status(), ['locked', 'paid', 'cancelled'], true) && PayrollRunResource::mayDo('run'))
                ->requiresConfirmation()->modalHeading(__('Cancel payroll run'))
                ->modalDescription(fn (): string => __('Cancel :summary? This cannot be undone.', ['summary' => $this->summaryLine()]))
                ->schema([Textarea::make('reason')->label(__('Reason'))->maxLength(255)])
                ->action(fn (array $data) => $this->act(fn () => app(PayrollService::class)->cancel($run(), $data['reason'] ?? null), __('Cancelled'))),

            Action::make('printAll')->label(__('Print all payslips'))->icon('lucide-printer')->color('gray')
                ->visible(fn (): bool => $this->payslips()->isNotEmpty())
                ->modalSubmitAction(false)->modalHeading(__('Payslips'))
                ->modalContent(fn (): \Illuminate\Contracts\Support\Htmlable => new \Illuminate\Support\HtmlString(
                    view('filament.restaurant.hr.payslips-print', [
                        'payslips' => $this->record->payslips()->with(['lines', 'employee', 'run.period'])->get(),
                    ])->render(),
                )),

            Action::make('bankFile')->label(__('Bank file CSV'))->icon('lucide-landmark')->color('gray')
                ->visible(fn (): bool => PayrollRunResource::mayDo('export'))
                ->action(fn (): StreamedResponse => $this->csv('bank-file', ['employee', 'account_name', 'account_number', 'amount'],
                    fn ($p): array => [$p->employee?->name, $p->employee?->account_name, $p->employee?->account_number, $p->net_minor])),

            Action::make('journal')->label(__('Journal CSV'))->icon('lucide-book')->color('gray')
                ->visible(fn (): bool => PayrollRunResource::mayDo('export'))
                ->action(fn (): StreamedResponse => $this->journal()),
        ];
    }

    private function csv(string $name, array $head, callable $row): StreamedResponse
    {
        $rows = $this->record->payslips()->with('employee')->get();

        return response()->streamDownload(function () use ($rows, $head, $row): void {
            $out = fopen('php://output', 'wb');
            fputcsv($out, $head);
            foreach ($rows as $p) {
                fputcsv($out, $row($p));
            }
            fclose($out);
        }, $name.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function journal(): StreamedResponse
    {
        $rows = $this->record->payslips()->get();
        $wages = (int) $rows->sum('gross_minor');
        $employerSs = (int) $rows->sum('ss_employer_minor');
        $net = (int) $rows->sum('net_minor');
        $tax = (int) $rows->sum('tax_minor');
        $ss = (int) ($rows->sum('ss_employee_minor') + $rows->sum('ss_employer_minor'));

        return response()->streamDownload(function () use ($wages, $employerSs, $net, $tax, $ss): void {
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['account', 'debit', 'credit']);
            fputcsv($out, ['Wages expense', $wages + $employerSs, 0]);
            fputcsv($out, ['Net pay payable', 0, $net]);
            fputcsv($out, ['Tax payable', 0, $tax]);
            fputcsv($out, ['Social security payable', 0, $ss]);
            fclose($out);
        }, 'journal-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
