<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table menu_schedules add constraint menu_schedules_one_target check ((menu_category_id is null) <> (menu_item_id is null))');
    }

    public function down(): void
    {
        DB::statement('alter table menu_schedules drop check menu_schedules_one_target');
    }
};
