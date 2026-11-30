<?php

declare(strict_types=1);

use App\Filament\Restaurant\Resources\FloorResource\ManageFloors;
use App\Filament\Restaurant\Resources\TableBlockResource\ManageTableBlocks;
use App\Filament\Restaurant\Resources\TableResource\ManageTables;
use App\Filament\Restaurant\Resources\ZoneResource\ManageZones;
use App\Models\Branch;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Floor;
use App\Models\TableBlock;

it('Floors: owner opens every screen, other restaurants stay hidden, QR codes stay inside their restaurant', function (): void {
    $other = withAllModules(restaurant('second-place'));
    [$foreign, $theirTable] = $other->run(function (): array {
        $branch = Branch::query()->firstOrFail();
        $floor = Floor::query()->create(['branch_id' => $branch->id, 'name' => 'Theirs']);
        $zone = DiningArea::query()->create(['branch_id' => $branch->id, 'floor_id' => $floor->id, 'name' => 'Their zone']);
        $table = DiningTable::query()->create(['branch_id' => $branch->id, 'dining_area_id' => $zone->id, 'name' => 'X1', 'seats' => 2]);
        $block = TableBlock::query()->create(['dining_table_id' => $table->id, 'starts_at' => now(), 'ends_at' => now()->addHour()]);

        return [[ManageFloors::class => [$floor], ManageZones::class => [$zone], ManageTables::class => [$table], ManageTableBlocks::class => [$block]], $table];
    });
    $tenant = withAllModules(restaurant());

    moduleSmoke($tenant, $other, ['floors', 'zones', 'tables', 'table-merges', 'table-blocks'], $foreign);

    $this->get(site($tenant, 't/'.$theirTable->qr_token))->assertNotFound();
    $this->get(site($other, 't/'.$theirTable->qr_token))->assertRedirect();
});
