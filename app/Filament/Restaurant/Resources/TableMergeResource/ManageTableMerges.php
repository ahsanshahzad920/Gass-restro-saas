<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\TableMergeResource;

use App\Filament\Restaurant\Resources\TableMergeResource;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\TableMerge;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\ValidationException;

class ManageTableMerges extends ManageRecords
{
    protected static string $resource = TableMergeResource::class;

    protected function getHeaderActions(): array
    {
        $tables = fn (Get $get): array => DiningTable::query()->where('branch_id', $get('branch_id'))->where('is_active', true)->orderBy('sort')->pluck('name', 'id')->all();

        return [
            Action::make('merge')->label(__('Merge tables'))->icon('lucide-merge')
                ->visible(fn (): bool => TableMergeResource::allowed('merge'))
                ->schema([
                    Select::make('branch_id')->label(__('Branch'))->required()->native()->live()
                        ->options(fn (): array => Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                        ->default(fn () => Branch::query()->where('is_default', true)->value('id')),
                    Select::make('table_ids')->label(__('Tables'))->multiple()->required()->minItems(2)->options($tables)->live(),
                    Select::make('primary_table_id')->label(__('Main table'))->required()->native()
                        ->options(fn (Get $get): array => array_intersect_key($tables($get), array_flip((array) $get('table_ids')))),
                ])
                ->action(function (array $data): void {
                    $ids = array_map(intval(...), $data['table_ids']);
                    $open = TableMerge::query()->whereNull('ended_at')->get()->contains(fn (TableMerge $m): bool => array_intersect($m->table_ids, $ids) !== []);

                    if ($open || DiningTable::query()->whereKey($ids)->where('branch_id', $data['branch_id'])->count() !== count($ids)) {
                        throw ValidationException::withMessages(['table_ids' => __('One of these tables is already merged, or belongs to another branch.')]);
                    }

                    $merge = TableMerge::query()->create([
                        'branch_id' => $data['branch_id'], 'primary_table_id' => (int) $data['primary_table_id'], 'table_ids' => $ids,
                        'merged_by_id' => auth()->id(), 'merged_at' => now(),
                    ]);
                    activity('tables')->causedBy(auth()->user())->performedOn($merge)->event('tables.merged')->withProperties(['tables' => $ids])->log('Tables merged');
                    Notification::make()->success()->title(__('Tables merged'))->send();
                }),
        ];
    }
}
