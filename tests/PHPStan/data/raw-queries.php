<?php

declare(strict_types=1);

namespace Tests\PHPStan\Data;

use App\Models\MenuItem;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

class RawQueries
{
    public function bad(ConnectionInterface $connection, string $table, string $sql, MenuItem $item): void
    {
        DB::table('orders')->get();
        DB::table('dinein.orders as o')->get();
        DB::table($table)->get();
        DB::select('select * from menu_items');
        DB::statement($sql);
        DB::query();
        DB::connection()->table('customers');
        $connection->update('update orders set status = 1');
        DB::table('plans')->join('orders', 'orders.id', '=', 'plans.id');
        MenuItem::query()->getQuery();
        MenuItem::query()->withoutGlobalScopes();
        $item->newQueryWithoutScopes();
    }

    public function good(): void
    {
        DB::table('plans')->get();
        DB::select('select * from plans');
        DB::transaction(fn (): int => 1);
        MenuItem::query()->where('is_active', true)->get();
        MenuItem::withoutTenancy()->count();
    }
}

class AllowedReport
{
    public function run(): void
    {
        DB::table('orders')->get();
    }
}
