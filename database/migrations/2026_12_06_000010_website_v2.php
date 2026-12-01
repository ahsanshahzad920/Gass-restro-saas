<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Optional 3D model per dish, shown in the item modal (Google model-viewer, AR on phones).
        Schema::table('menu_items', function (Blueprint $table) {
            $table->string('model_glb', 255)->nullable()->after('contains_note')->comment('Public-disk path of a .glb, max 5 MB');
        });

        // The three themes are now heritage, dessert and fastfood (they replace masala, scoop and bite).
        Schema::table('tenant_sites', function (Blueprint $table) {
            $table->string('theme_key', 32)->default('heritage')->change();
        });
        foreach (['masala' => 'heritage', 'scoop' => 'dessert', 'bite' => 'fastfood'] as $from => $to) {
            DB::table('tenant_sites')->where('theme_key', $from)->update(['theme_key' => $to]);
        }
    }

    public function down(): void
    {
        foreach (['heritage' => 'masala', 'dessert' => 'scoop', 'fastfood' => 'bite'] as $from => $to) {
            DB::table('tenant_sites')->where('theme_key', $from)->update(['theme_key' => $to]);
        }
        Schema::table('tenant_sites', fn (Blueprint $table) => $table->string('theme_key', 32)->default('masala')->change());
        Schema::table('menu_items', fn (Blueprint $table) => $table->dropColumn('model_glb'));
    }
};
