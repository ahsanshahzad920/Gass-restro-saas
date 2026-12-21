<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kitchen stations were free text, so products were saved as "Grill"/"Fryer" while the KDS and
 * order items use lowercase ids ("grill"/"fryer"). That mismatch made products show "Unassigned"
 * and station filtering miss them. Canonicalise every station to a lowercase, trimmed id.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['menu_items', 'order_items'] as $table) {
            DB::table($table)->whereNotNull('kitchen_station')->where('kitchen_station', '!=', '')
                ->update(['kitchen_station' => DB::raw('LOWER(TRIM(kitchen_station))')]);
        }
    }

    public function down(): void
    {
        // One-way normalisation; the original casing is not restorable and was not meaningful.
    }
};
