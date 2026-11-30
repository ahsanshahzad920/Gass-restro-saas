<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Staff\PosPin;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Register;

/** A register per branch, and PINs for the demo staff (owner 1111, manager 2222, cashier 3333, kitchen 4444). */
final class PosDemo
{
    public static function run(): void
    {
        foreach (Branch::query()->get() as $branch) {
            Register::query()->firstOrCreate(['branch_id' => $branch->id, 'name' => 'Front counter'], ['is_active' => true]);
        }

        $pins = ['owner@example.com' => '1111', 'manager@example.com' => '2222', 'cashier@example.com' => '3333', 'kitchen@example.com' => '4444'];
        foreach (Membership::query()->with('user')->whereNull('pos_pin')->get() as $membership) {
            if (isset($pins[$membership->user?->email])) {
                app(PosPin::class)->set($membership, $pins[$membership->user->email]);
            }
        }
    }
}
