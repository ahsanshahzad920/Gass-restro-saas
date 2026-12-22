<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\AttendanceResource;

use App\Filament\Restaurant\Resources\Hr\AttendanceResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageAttendance extends ManageRecords
{
    protected static string $resource = AttendanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // CSV report of the current scope (daily / late / absence / overtime all come from these columns).
            Action::make('export')->label(__('Export CSV'))->icon('lucide-download')->color('gray')
                ->action(function (): StreamedResponse {
                    $rows = AttendanceResource::getEloquentQuery()->with('employee')->orderByDesc('work_date')->get();

                    return response()->streamDownload(function () use ($rows): void {
                        $out = fopen('php://output', 'wb');
                        fputcsv($out, ['date', 'employee', 'status', 'worked_minutes', 'late_minutes', 'early_leave_minutes', 'overtime_minutes', 'corrected']);
                        foreach ($rows as $a) {
                            fputcsv($out, [$a->work_date?->toDateString(), $a->employee?->name, $a->status, $a->worked_minutes, $a->late_minutes, $a->early_leave_minutes, $a->overtime_minutes, $a->is_corrected ? 'yes' : 'no']);
                        }
                        fclose($out);
                    }, 'attendance-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
                }),
        ];
    }
}
