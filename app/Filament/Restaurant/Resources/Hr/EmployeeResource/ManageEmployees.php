<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\EmployeeResource;

use App\Actions\Hr\ImportEmployees;
use App\Filament\Restaurant\Resources\Hr\EmployeeResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageEmployees extends ManageRecords
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),

            // CSV import with a dry-run preview (validate + count before writing).
            Action::make('import')
                ->label(__('Import CSV'))->icon('lucide-upload')->color('gray')
                ->visible(fn (): bool => auth()->user()?->can('hrms.employees.create') ?? false)
                ->schema([
                    FileUpload::make('file')->label(__('CSV file'))->acceptedFileTypes(['text/csv', 'text/plain'])->storeFiles(false)->required()
                        ->helperText(__('Columns: name, email, phone, employment_type, hire_date, branch, department, designation.')),
                    Toggle::make('dry_run')->label(__('Only check the file, do not import yet'))->default(true),
                ])
                ->action(function (array $data): void {
                    $summary = app(ImportEmployees::class)->handle($data['file']->getRealPath(), (bool) $data['dry_run']);
                    $errors = array_slice($summary['errors'], 0, 5);
                    $body = $data['dry_run']
                        ? __(':valid of :total rows are valid.', ['valid' => $summary['valid'], 'total' => $summary['total']])
                        : __(':n employees imported.', ['n' => $summary['imported']]);
                    Notification::make()->{$summary['errors'] === [] ? 'success' : 'warning'}()
                        ->title($data['dry_run'] ? __('Dry run complete') : __('Import complete'))
                        ->body($body.($errors === [] ? '' : ' '.implode(' ', $errors)))->send();
                }),

            // Self-contained CSV export; bank/ID columns are only included with the permission to see them.
            Action::make('export')
                ->label(__('Export'))->icon('lucide-download')->color('gray')
                ->visible(fn (): bool => auth()->user()?->can('hrms.employees.export') ?? false)
                ->action(function (): StreamedResponse {
                    $bank = auth()->user()?->can('hrms.employees.view_bank') ?? false;
                    $rows = EmployeeResource::getEloquentQuery()->with(['branch', 'department', 'designation'])->orderBy('code')->get();

                    return response()->streamDownload(function () use ($rows, $bank): void {
                        $out = fopen('php://output', 'wb');
                        $head = ['code', 'name', 'email', 'phone', 'branch', 'department', 'designation', 'employment_type', 'hire_date', 'active'];
                        if ($bank) {
                            $head = [...$head, 'id_number', 'bank_name', 'account_name', 'account_number', 'swift'];
                        }
                        fputcsv($out, $head);
                        foreach ($rows as $e) {
                            $line = [$e->code, $e->name, $e->email, $e->phone, $e->branch?->name, $e->department?->name, $e->designation?->name, $e->employment_type, $e->hire_date?->toDateString(), $e->is_active ? 'yes' : 'no'];
                            if ($bank) {
                                $line = [...$line, $e->id_number, $e->bank_name, $e->account_name, $e->account_number, $e->swift];
                            }
                            fputcsv($out, $line);
                        }
                        fclose($out);
                    }, 'employees-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
                }),
        ];
    }
}
