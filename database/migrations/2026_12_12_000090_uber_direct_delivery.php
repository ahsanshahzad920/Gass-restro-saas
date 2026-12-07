<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Website delivery by Uber Direct couriers: the Uber delivery behind an order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('delivery_provider_id', 100)->nullable()->after('delivery_longitude')->index();
            $table->string('delivery_status', 32)->nullable()->after('delivery_provider_id');
            $table->string('delivery_tracking_url', 500)->nullable()->after('delivery_status');
            $table->string('courier_name', 120)->nullable()->after('delivery_tracking_url');
            $table->string('delivery_error', 255)->nullable()->after('courier_name');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['delivery_provider_id', 'delivery_status', 'delivery_tracking_url', 'courier_name', 'delivery_error']));
    }
};
