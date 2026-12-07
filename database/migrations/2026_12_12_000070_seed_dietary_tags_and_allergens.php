<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Products → Website extras lists these; a database restored without reference data had none. Adds only missing keys. */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach ([
            'dietary_tags' => ['vegetarian' => 'Vegetarian', 'vegan' => 'Vegan', 'gluten_free' => 'Gluten free'],
            'allergens' => ['nuts' => 'Nuts', 'dairy' => 'Dairy', 'gluten' => 'Gluten', 'egg' => 'Egg', 'soy' => 'Soy', 'sesame' => 'Sesame'],
        ] as $table => $rows) {
            $sort = 0;
            foreach ($rows as $key => $name) {
                DB::table($table)->insertOrIgnore(['key' => $key, 'name' => json_encode(['en' => $name]), 'sort' => $sort++, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void {}
};
