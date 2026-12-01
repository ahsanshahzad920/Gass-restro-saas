<?php

declare(strict_types=1);

namespace App\Support\Growth;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTier;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Points: earned on completed orders (tier multiplier applied), spent on rewards, expired after
 * the program's expiry days, adjusted by hand with a note. The customer row keeps the balance.
 */
final class Loyalty
{
    public function program(): ?LoyaltyProgram
    {
        return LoyaltyProgram::query()->where('is_active', true)->orderBy('id')->first();
    }

    public function earn(Order $order): ?LoyaltyTransaction
    {
        $program = $this->program();

        if ($program === null || $order->customer_id === null || $order->status !== OrderStatus::Completed
            || LoyaltyTransaction::query()->where('order_id', $order->id)->where('type', 'earn')->exists()) {
            return null;
        }

        return DB::transaction(function () use ($order, $program): ?LoyaltyTransaction {
            $customer = Customer::query()->lockForUpdate()->findOrFail($order->customer_id);
            $tier = LoyaltyTier::query()->find($customer->getAttribute('loyalty_tier_id'));
            $spent = ($order->total_minor - $order->tip_minor - $order->refunded_minor) / 100;
            $points = (int) floor($spent * (float) $program->points_per_unit * (float) ($tier->multiplier ?? 1));

            if ($points <= 0) {
                return null;
            }

            $txn = LoyaltyTransaction::query()->create([
                'customer_id' => $customer->id, 'loyalty_program_id' => $program->id, 'type' => 'earn', 'points' => $points, 'order_id' => $order->id,
                'expires_at' => $program->expiry_days ? now()->addDays($program->expiry_days) : null,
            ]);
            $this->apply($customer, $points, $points);

            return $txn;
        });
    }

    public function redeem(Customer $customer, LoyaltyReward $reward, ?Order $order = null): LoyaltyTransaction
    {
        return DB::transaction(function () use ($customer, $reward, $order): LoyaltyTransaction {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $txn = LoyaltyTransaction::query()->create([
                'customer_id' => $customer->id, 'loyalty_program_id' => $reward->loyalty_program_id, 'type' => 'redeem', 'points' => -$reward->points_cost,
                'order_id' => $order?->id, 'loyalty_reward_id' => $reward->id, 'note' => $reward->name,
            ]);
            $this->apply($customer, -$reward->points_cost, 0);

            return $txn;
        });
    }

    public function adjust(Customer $customer, int $points, string $note, User $by): LoyaltyTransaction
    {
        return DB::transaction(function () use ($customer, $points, $note, $by): LoyaltyTransaction {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $txn = LoyaltyTransaction::query()->create(['customer_id' => $customer->id, 'type' => 'adjust', 'points' => $points, 'note' => $note, 'user_id' => $by->id]);
            $this->apply($customer, $points, max(0, $points));

            return $txn;
        });
    }

    /** Expires what is left of earn lines past their date. Returns the points expired. */
    public function expire(): int
    {
        $total = 0;

        foreach (LoyaltyTransaction::query()->where('type', 'earn')->whereNull('expired_at')->where('expires_at', '<', now())->get() as $earn) {
            DB::transaction(function () use ($earn, &$total): void {
                $customer = Customer::query()->lockForUpdate()->findOrFail($earn->customer_id);
                $points = min($earn->points, max(0, (int) $customer->getAttribute('points_balance')));
                $earn->forceFill(['expired_at' => now()])->save();

                if ($points > 0) {
                    LoyaltyTransaction::query()->create(['customer_id' => $customer->id, 'loyalty_program_id' => $earn->loyalty_program_id, 'type' => 'expire', 'points' => -$points, 'note' => 'Points from '.$earn->created_at?->format('d M Y')]);
                    $this->apply($customer, -$points, 0);
                    $total += $points;
                }
            });
        }

        return $total;
    }

    private function apply(Customer $customer, int $balanceChange, int $lifetimeChange): void
    {
        $lifetime = (int) $customer->getAttribute('lifetime_points') + $lifetimeChange;
        $program = $this->program();
        $tier = $program === null ? null : LoyaltyTier::query()->where('loyalty_program_id', $program->id)->where('min_points', '<=', $lifetime)->orderByDesc('min_points')->first();

        $customer->forceFill([
            'points_balance' => (int) $customer->getAttribute('points_balance') + $balanceChange,
            'lifetime_points' => $lifetime,
            'loyalty_tier_id' => $tier?->id,
        ])->save();
    }
}
