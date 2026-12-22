<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\PayslipResource;

use App\Filament\Restaurant\Resources\Hr\PayslipResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManagePayslips extends ManageRecords
{
    protected static string $resource = PayslipResource::class;

    protected function getHeaderActions(): array
    {
        $allowed = fn (): bool => auth()->user()?->can('hrms.payroll.export') ?? false;

        return [
            // Payslip register: one row per payslip with the full breakdown.
            Action::make('register')->label(__('Register CSV'))->icon('lucide-download')->color('gray')->visible($allowed)
                ->action(fn (): StreamedResponse => $this->csv('payslip-register', ['period', 'employee', 'gross', 'taxable', 'tax', 'social_security', 'deductions', 'net', 'employer_cost', 'status'],
                    fn ($p): array => [$p->run?->period?->name, $p->employee?->name, $p->gross_minor, $p->taxable_minor, $p->tax_minor, $p->ss_employee_minor, $p->deductions_minor, $p->net_minor, $p->employer_cost_minor, $p->status])),

            // Bank file: who to pay and how much (paid/approved payslips with net > 0).
            Action::make('bankFile')->label(__('Bank file CSV'))->icon('lucide-landmark')->color('gray')->visible($allowed)
                ->action(fn (): StreamedResponse => $this->csv('bank-file', ['employee', 'account_name', 'account_number', 'amount'],
                    fn ($p): array => [$p->employee?->name, $p->employee?->account_name, $p->employee?->account_number, $p->net_minor])),

            // Accounting journal: wages expense vs liabilities (net to staff, tax + SS to remit).
            Action::make('journal')->label(__('Journal CSV'))->icon('lucide-book')->color('gray')->visible($allowed)
                ->action(fn (): StreamedResponse => $this->journal()),
        ];
    }

    private function csv(string $name, array $head, callable $row): StreamedResponse
    {
        $rows = PayslipResource::getEloquentQuery()->with(['employee', 'run.period'])->get();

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
        $rows = PayslipResource::getEloquentQuery()->get();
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
