<?php

declare(strict_types=1);

namespace App\Support\Growth;

use App\Enums\OrderStatus;
use App\Filament\Restaurant\Concerns\Money;
use App\Models\Customer;
use App\Models\LoyaltyGift;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyPromotion;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTier;
use App\Models\LoyaltyTransaction;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
            $spent = Money::major($order->total_minor - $order->tip_minor - $order->refunded_minor);
            $points = $this->withPromotions($order, $customer, $program, $spent * (float) $program->points_per_unit * (float) ($tier->multiplier ?? 1));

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

    /**
     * Reverse earned points in proportion to what has been refunded on the order. Idempotent and
     * cumulative: re-running after another refund only takes back the newly-owed points.
     */
    public function syncRefund(Order $order): ?LoyaltyTransaction
    {
        if ($this->program() === null || $order->customer_id === null) {
            return null;
        }

        $earn = LoyaltyTransaction::query()->where('order_id', $order->id)->where('type', 'earn')->first();
        if ($earn === null || $earn->points <= 0) {
            return null;
        }

        return DB::transaction(function () use ($order, $earn): ?LoyaltyTransaction {
            // One "reverse" row per order (unique index); keep its running total and apply only the delta.
            $existing = LoyaltyTransaction::query()->where('order_id', $order->id)->where('type', 'reverse')->first();
            $base = max(1, $order->total_minor - $order->tip_minor);
            $targetReversed = min($earn->points, (int) floor($earn->points * min($order->refunded_minor, $base) / $base));
            $toReverse = $targetReversed - ($existing !== null ? abs((int) $existing->points) : 0);
            if ($toReverse <= 0) {
                return $existing;
            }

            $customer = Customer::query()->lockForUpdate()->findOrFail($order->customer_id);
            if ($existing !== null) {
                $existing->forceFill(['points' => -$targetReversed])->save();
            } else {
                $existing = LoyaltyTransaction::query()->create([
                    'customer_id' => $customer->id, 'loyalty_program_id' => $earn->loyalty_program_id, 'type' => 'reverse',
                    'points' => -$targetReversed, 'order_id' => $order->id,
                ]);
            }
            $this->apply($customer, -$toReverse, -$toReverse);

            return $existing;
        });
    }

    /** Active loyalty promotions raise the points of an order. */
    private function withPromotions(Order $order, Customer $customer, LoyaltyProgram $program, float $base): int
    {
        $promotions = LoyaltyPromotion::query()->where('loyalty_program_id', $program->id)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))->get();
        $points = $base;

        foreach ($promotions->where('type', 'multiplier') as $p) {
            $points = max($points, $base * (float) $p->value);
        }

        foreach ($promotions->where('type', 'category_boost') as $p) {
            $inCategory = (int) $order->items()->whereIn('menu_item_id', MenuItem::query()->where('menu_category_id', $p->menu_category_id)->select('id'))->sum('total_minor');
            $points += Money::major($inCategory) * (float) $program->points_per_unit * max(0, (float) $p->value - 1);
        }

        foreach ($promotions->where('type', 'bonus_points') as $p) {
            $points += (float) $p->value;
        }

        if (! LoyaltyTransaction::query()->where('customer_id', $customer->id)->where('type', 'earn')->exists()) {
            foreach ($promotions->where('type', 'new_member') as $p) {
                $points += (float) $p->value;
            }
        }

        return (int) floor($points);
    }

    /**
     * Spends points on a reward and gives the customer a gift to use later. A tier upgrade applies at once.
     */
    public function redeemToGift(Customer $customer, LoyaltyReward $reward, ?User $by = null): LoyaltyGift
    {
        return DB::transaction(function () use ($customer, $reward, $by): LoyaltyGift {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $reward = LoyaltyReward::query()->with(['minTier', 'program'])->findOrFail($reward->id);

            if (! $reward->is_active || ($reward->program !== null && ! $reward->program->is_active)) {
                throw ValidationException::withMessages(['reward' => __('This reward is not available.')]);
            }
            if ((int) $customer->getAttribute('points_balance') < $reward->points_cost) {
                throw ValidationException::withMessages(['reward' => __(':name has :points points; this reward needs :cost.', ['name' => $customer->name, 'points' => $customer->getAttribute('points_balance'), 'cost' => $reward->points_cost])]);
            }
            if ($reward->minTier !== null && (int) $customer->getAttribute('lifetime_points') < $reward->minTier->min_points) {
                throw ValidationException::withMessages(['reward' => __('This reward is for :tier members.', ['tier' => $reward->minTier->name])]);
            }

            LoyaltyTransaction::query()->create([
                'customer_id' => $customer->id, 'loyalty_program_id' => $reward->loyalty_program_id, 'type' => 'redeem', 'points' => -$reward->points_cost,
                'loyalty_reward_id' => $reward->id, 'note' => $reward->name, 'user_id' => $by?->id,
            ]);
            $this->apply($customer, -$reward->points_cost, 0);

            $upgrade = $reward->type === 'tier_upgrade' && $reward->target_tier_id !== null;
            if ($upgrade) {
                $customer->forceFill(['loyalty_tier_id' => $reward->target_tier_id])->save();
            }

            return LoyaltyGift::query()->create([
                'customer_id' => $customer->id, 'loyalty_reward_id' => $reward->id, 'points_spent' => $reward->points_cost,
                'status' => $upgrade ? 'used' : 'available', 'used_at' => $upgrade ? now() : null,
                'code' => $reward->type === 'voucher_code' ? strtoupper(Str::random(4).'-'.Str::random(4)) : null,
                'valid_until' => $reward->validity_days ? now()->addDays($reward->validity_days) : null,
            ]);
        });
    }

    /** Gifts past their date expire; every customer's tier follows their lifetime points. */
    public function upkeep(): int
    {
        $expired = LoyaltyGift::query()->where('status', 'available')->whereNotNull('valid_until')->where('valid_until', '<', now())->update(['status' => 'expired']);

        Customer::query()->where('lifetime_points', '>', 0)->each(function (Customer $c): void {
            $program = $this->program();
            $tier = $program === null ? null : LoyaltyTier::query()->where('loyalty_program_id', $program->id)->where('min_points', '<=', (int) $c->getAttribute('lifetime_points'))->orderByDesc('min_points')->first();
            if ((int) $c->getAttribute('loyalty_tier_id') !== (int) $tier?->id) {
                $c->forceFill(['loyalty_tier_id' => $tier?->id])->save();
            }
        });

        return $expired;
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

    /**
     * On a refund: keep the customer's spend net of refunds, and claw back the points earned for the
     * order in proportion to the refunded share of its eligible spend (recording a reversal transaction).
     */
    public function reverseForRefund(Order $order, int $refundAmount): void
    {
        if ($order->customer_id === null || $order->is_test || $refundAmount <= 0) {
            return;
        }

        DB::transaction(function () use ($order): void {
            $customer = Customer::query()->lockForUpdate()->find($order->customer_id);
            if ($customer === null) {
                return;
            }

            // Spend, net of refunds, across the customer's completed non-test orders.
            $customer->forceFill(['total_spent_minor' => (int) Order::query()->where('customer_id', $customer->id)
                ->where('status', OrderStatus::Completed)->where('is_test', false)->sum(DB::raw('total_minor - refunded_minor'))])->save();

            // Reverse points proportional to the total refunded so far, net of any already reversed.
            $earned = (int) LoyaltyTransaction::query()->where('order_id', $order->id)->where('type', 'earn')->sum('points');
            if ($earned <= 0) {
                return;
            }
            $eligible = max(1, (int) $order->total_minor - (int) $order->tip_minor);
            $shouldReverse = (int) round($earned * min((int) $order->refunded_minor, $eligible) / $eligible);
            $alreadyReversed = -1 * (int) LoyaltyTransaction::query()->where('order_id', $order->id)->where('type', 'refund')->sum('points');
            $delta = max(0, min($earned - $alreadyReversed, $shouldReverse - $alreadyReversed));
            if ($delta <= 0) {
                return;
            }

            LoyaltyTransaction::query()->create([
                'customer_id' => $customer->id, 'type' => 'refund', 'points' => -$delta, 'order_id' => $order->id,
                'note' => __('Reversed on refund'),
            ]);
            $this->apply($customer, -$delta, -$delta);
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
