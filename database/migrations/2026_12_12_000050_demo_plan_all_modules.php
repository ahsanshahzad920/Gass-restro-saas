<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The complimentary "demo-all" plan stored a snapshot of the module list, so modules added later
 * (website, assistant) were off and owners got 403. "*" now grants every module.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('plans')->where('key', 'demo-all')->get(['id', 'features']) as $plan) {
            $features = json_decode((string) $plan->features, true) ?: [];
            $features['*'] = true;
            DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features)]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('plans')->where('key', 'demo-all')->get(['id', 'features']) as $plan) {
            $features = json_decode((string) $plan->features, true) ?: [];
            unset($features['*']);
            DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features)]);
        }
    }
};
