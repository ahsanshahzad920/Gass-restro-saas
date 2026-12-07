<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\SiteSubscriberResource;

use App\Filament\Restaurant\Resources\SiteSubscriberResource;
use App\Models\SiteSubscriber;
use App\Support\Branches\LocalTime;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageSiteSubscribers extends ManageRecords
{
    protected static string $resource = SiteSubscriberResource::class;

    protected function getHeaderActions(): array
    {
        return [Action::make('export')->label(__('Export CSV'))->icon('lucide-download')->action(fn (): StreamedResponse => $this->export())];
    }

    private function export(): StreamedResponse
    {
        activity('website')->causedBy(auth()->user())->event('website.subscribers.export')->log('Newsletter subscribers exported');

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['email', 'language', 'signed_up']);
            SiteSubscriber::query()->orderBy('id')->chunk(500, function ($rows) use ($out): void {
                foreach ($rows as $row) {
                    // A leading = + - @ would run as a formula in a spreadsheet.
                    fputcsv($out, [preg_replace('/^[=+\-@]/', "'$0", $row->email), $row->locale, LocalTime::of($row->created_at)?->toDateTimeString()]);
                }
            });
            fclose($out);
        }, 'newsletter-subscribers-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
