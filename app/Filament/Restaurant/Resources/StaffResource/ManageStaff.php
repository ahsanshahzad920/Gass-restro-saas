<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\StaffResource;

use App\Actions\Staff\ImportStaff;
use App\Actions\Staff\InviteStaff;
use App\Filament\Restaurant\Concerns\ExportsFromHeader;
use App\Filament\Restaurant\Pages\DataTransfers;
use App\Filament\Restaurant\Resources\StaffResource;
use App\Models\Branch;
use App\Models\Tenant;
use App\Support\Staff\AssignableRoles;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ManageStaff extends ManageRecords
{
    use ExportsFromHeader;

    protected static string $resource = StaffResource::class;

    protected function getHeaderActions(): array
    {
        $branches = fn (): array => Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();

        return [
            Action::make('invite')->label(__('Invite'))->icon('lucide-user-plus')
                ->visible(fn (): bool => StaffResource::allowed('create'))
                ->schema([
                    TextInput::make('email')->label(__('Email'))->email()->required(),
                    Select::make('role')->label(__('Role'))->required()->native()
                        ->options(fn (): array => array_diff_key(app(AssignableRoles::class)->options(auth()->user()), ['owner' => true])),
                    CheckboxList::make('branches')->label(__('Branches'))->options($branches)->columns(2),
                ])
                ->action(function (array $data): void {
                    $tenant = tenant();
                    assert($tenant instanceof Tenant);
                    // InviteStaff refuses an un-grantable role or an address that already works here; its
                    // ValidationException key doesn't map to the nested modal field, so surface it as a toast.
                    try {
                        app(InviteStaff::class)->handle($tenant, auth()->user(), $data['email'], $data['role'], $data['branches'] === [] ? null : array_map(intval(...), $data['branches']));
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();

                        throw new Halt;
                    }
                    Notification::make()->success()->title(__('Invitation sent'))->body(__('The link works for :days days.', ['days' => config('dinein.invitation_days')]))->send();
                }),
            Action::make('import')->label(__('Import'))->icon('lucide-upload')->color('gray')
                ->visible(fn (): bool => StaffResource::allowed('import'))
                ->modalDescription(__('A CSV file with the columns email, name, role and branches. Separate several branch short names with ;.'))
                ->schema([
                    FileUpload::make('file')->label(__('CSV file'))->disk('local')->directory('imports')->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])->maxSize(1024)->required()->storeFileNamesIn('file_name'),
                    Toggle::make('dry_run')->label(__('Only check the file, do not invite anyone'))->default(true),
                ])
                ->action(function (array $data): void {
                    $tenant = tenant();
                    assert($tenant instanceof Tenant);
                    $path = Storage::disk('local')->path($data['file']);
                    $report = app(ImportStaff::class)->handle($tenant, auth()->user(), $path, (string) ($data['file_name'] ?? 'staff.csv'), (bool) $data['dry_run']);
                    Storage::disk('local')->delete($data['file']);

                    Notification::make()->{$report->problems === [] ? 'success' : 'warning'}()
                        ->title($report->dry_run ? __('File checked') : __('Import finished'))
                        ->body(__(':valid of :total rows are valid.', ['valid' => $report->valid_rows, 'total' => $report->total_rows]).($report->dry_run ? '' : ' '.__(':count invited.', ['count' => $report->imported_rows])))
                        ->actions([Action::make('report')->label(__('See the report'))->url(DataTransfers::getUrl())])
                        ->persistent()->send();
                }),
            ...$this->exportActions('staff'),
        ];
    }
}
