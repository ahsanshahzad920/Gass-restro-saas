<?php

declare(strict_types=1);

namespace App\Actions\Branches;

use App\Models\Branch;
use App\Models\Membership;
use App\Models\Order;
use App\Models\OrderCounter;
use App\Models\PosSession;
use App\Models\Reservation;
use App\Models\TenantSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A branch with history (orders, sessions, stock, bookings) is only deactivated.
 * An unused branch is deleted, together with its settings, in one transaction.
 */
final class RemoveBranch
{
    /** Models whose rows make a branch "used". Later waves add theirs here. */
    public const array HISTORY = [Order::class, PosSession::class, Reservation::class, OrderCounter::class];

    /** @return 'deleted'|'deactivated' */
    public function handle(Branch $branch): string
    {
        if ($branch->is_default) {
            throw ValidationException::withMessages(['branch' => __('The main branch cannot be removed. Make another branch the main one first.')]);
        }

        return DB::transaction(function () use ($branch): string {
            $branch = Branch::query()->lockForUpdate()->findOrFail($branch->id);

            if ($this->hasHistory($branch)) {
                $branch->forceFill(['is_active' => false])->save();
                activity('branches')->performedOn($branch)->event('branch.deactivated')->log('Branch deactivated');

                return 'deactivated';
            }

            TenantSetting::query()->where('branch_id', $branch->id)->delete();
            $branch->staff()->detach();
            Membership::query()->where('branch_id', $branch->id)->update(['branch_id' => null]);
            activity('branches')->performedOn($branch)->event('branch.deleted')->withProperties(['name' => $branch->name])->log('Branch deleted');
            $branch->forceDelete();

            return 'deleted';
        });
    }

    public function hasHistory(Branch $branch): bool
    {
        foreach (self::HISTORY as $model) {
            if ($model::query()->where('branch_id', $branch->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
