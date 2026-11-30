<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Branch;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Floor;

/** A floor with zones and tables at each branch. Every table gets its own QR code. */
final class FloorsDemo
{
    public static function run(): void
    {
        if (Floor::query()->exists()) {
            return;
        }

        foreach (Branch::query()->get() as $branch) {
            $floor = Floor::query()->create(['branch_id' => $branch->id, 'name' => 'Ground floor']);
            $n = 1;
            foreach (['Window' => [2, 2, 4], 'Main room' => [4, 4, 6, 6], 'Courtyard' => [4, 8]] as $zone => $seats) {
                $area = DiningArea::query()->create(['branch_id' => $branch->id, 'floor_id' => $floor->id, 'name' => $zone]);
                foreach ($seats as $i => $count) {
                    DiningTable::query()->create([
                        'branch_id' => $branch->id, 'dining_area_id' => $area->id, 'name' => 'T'.$n++, 'seats' => $count,
                        'shape' => $count > 6 ? 'long' : ($count === 2 ? 'round' : 'square'), 'pos_x' => 10 + $i * 20, 'pos_y' => 20, 'is_active' => true,
                    ]);
                }
            }
        }
    }
}
