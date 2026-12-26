<?php

declare(strict_types=1);

namespace App\Support\Growth;

use App\Enums\CouponType;
use App\Enums\OrderType;
use App\Models\Branch;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Customer;
use App\Models\GiftCard;
use App\Models\LoyaltyGift;
use App\Models\MenuItem;
use App\Models\VoucherCode;
use App\Support\Branches\BusinessDay;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Works out discounts for a basket, the same way at the POS and online.
 * One coupon per order (a manual discount, else the better of a voucher and the best promotion),
 * plus at most one loyalty reward. PlaceOrder spreads the result over the lines before tax.
 *
 * A basket line: ['menu_item_id' => int, 'quantity' => int, 'unit' => int (minor units incl. options)].
 */
final class Pricing
{
    /**
     * @param  list<array{menu_item_id: int, quantity: int, unit: int}>  $lines
     * @return list<array<string, mixed>>
     */
    public function discounts(Branch $branch, OrderType $type, array $lines, ?Customer $customer = null, ?string $code = null, ?int $manualId = null, ?int $giftId = null, ?CarbonInterface $at = null): array
    {
        $code = $code !== null ? strtoupper(trim($code)) : null;
        $subtotal = array_sum(array_map(fn ($l) => $l['unit'] * $l['quantity'], $lines));
        $discounts = [];

        if ($subtotal <= 0) {
            return [];
        }

        $coupon = null;
        if ($manualId !== null) {
            $coupon = $this->apply(Coupon::query()->where('kind', 'manual')->findOrFail($manualId), $branch, $type, $lines, $customer, null, true, $at);
        } else {
            $voucher = ($code !== null && $code !== '' && ! $this->isGiftCard($code)) ? $this->voucher($code, $branch, $type, $lines, $customer, $at) : null;
            $promotion = $this->bestPromotion($branch, $type, $lines, $customer, $at);
            $coupon = ($voucher['amount_minor'] ?? 0) >= ($promotion['amount_minor'] ?? 0) ? $voucher : $promotion;
        }

        if ($coupon !== null && $coupon['amount_minor'] > 0) {
            $discounts[] = $coupon;
        }

        if ($giftId !== null) {
            $discounts[] = $this->gift($giftId, $customer, $lines, $subtotal - ($coupon['amount_minor'] ?? 0));
        }

        return $discounts;
    }

    public function isGiftCard(string $code): bool
    {
        return GiftCard::query()->where('code', strtoupper(trim($code)))->exists();
    }

    /**
     * @param  list<array{menu_item_id: int, quantity: int, unit: int}>  $lines
     * @return array<string, mixed>
     */
    private function voucher(string $code, Branch $branch, OrderType $type, array $lines, ?Customer $customer, ?CarbonInterface $at = null): array
    {
        $voucherCode = VoucherCode::query()->with('coupon')->where('code', $code)->first();
        $coupon = $voucherCode !== null ? $voucherCode->coupon : Coupon::query()->where('kind', 'voucher')->where('code', $code)->first();

        if ($coupon === null || $coupon->getAttribute('kind') !== 'voucher') {
            throw ValidationException::withMessages(['code' => __('That code is not valid.')]);
        }

        $result = $this->apply($coupon, $branch, $type, $lines, $customer, $code, true, $at);

        return $result + ['voucher_code_id' => $voucherCode?->id];
    }

    /**
     * @param  list<array{menu_item_id: int, quantity: int, unit: int}>  $lines
     * @return array<string, mixed>|null
     */
    private function bestPromotion(Branch $branch, OrderType $type, array $lines, ?Customer $customer, ?CarbonInterface $at = null): ?array
    {
        $best = null;

        foreach (Coupon::query()->where('kind', 'promotion')->where('is_active', true)->get() as $promotion) {
            $result = $this->apply($promotion, $branch, $type, $lines, $customer, null, false, $at);
            if ($result !== null && $result['amount_minor'] > ($best['amount_minor'] ?? 0)) {
                $best = $result;
            }
        }

        return $best;
    }

    /**
     * Checks every rule of a coupon. Explicit choices (a code, a manual discount) explain why they fail;
     * automatic promotions just do not apply.
     *
     * @param  list<array{menu_item_id: int, quantity: int, unit: int}>  $lines
     * @return array<string, mixed>|null
     */
    private function apply(Coupon $coupon, Branch $branch, OrderType $type, array $lines, ?Customer $customer, ?string $code, bool $explain, ?CarbonInterface $at = null): ?array
    {
        $fail = function (string $message) use ($explain): ?array {
            if ($explain) {
                throw ValidationException::withMessages(['code' => $message]);
            }

            return null;
        };

        // The weekday and happy-hour window are judged by WHEN the order is for (its pickup / scheduled
        // time), not when it is placed, so a 12:20pm pickup gets the "12–3pm" offer (BUG-09).
        $now = now();
        $local = ($at ?? $now)->copy()->setTimezone(BusinessDay::timezone($branch));
        $rules = (array) ($coupon->getAttribute('rules') ?? []);

        if (! $coupon->is_active || ($coupon->starts_at && $coupon->starts_at->isFuture()) || ($coupon->ends_at && $coupon->ends_at->isPast())) {
            return $fail(__('That code is not valid right now.'));
        }

        if ($coupon->order_types && ! in_array($type->value, (array) $coupon->order_types, true)) {
            return $fail(__('That code does not apply to this kind of order.'));
        }

        if (! empty($rules['weekdays']) && ! in_array($local->isoWeekday(), array_map(intval(...), (array) $rules['weekdays']), true)) {
            return $fail(__('That offer does not run today.'));
        }

        if (! empty($rules['from']) && ! empty($rules['until']) && ($local->format('H:i') < $rules['from'] || $local->format('H:i') >= $rules['until'])) {
            return $fail(__('That offer runs from :from to :until.', ['from' => $rules['from'], 'until' => $rules['until']]));
        }

        if ($coupon->max_uses !== null && $coupon->used_count >= $coupon->max_uses) {
            return $fail(__('That code has been used up.'));
        }

        if ($coupon->max_uses_per_customer !== null) {
            if ($customer === null) {
                return $fail(__('Choose the customer to use this code.'));
            }
            if (CouponRedemption::query()->where('coupon_id', $coupon->id)->where('customer_id', $customer->id)->count() >= $coupon->max_uses_per_customer) {
                return $fail(__('This customer has already used that code.'));
            }
        }

        $eligible = $this->eligible($lines, $rules);
        if ($eligible <= 0) {
            return $fail(__('Nothing in this order qualifies for that offer.'));
        }

        if ($coupon->min_order_minor > 0 && array_sum(array_map(fn ($l) => $l['unit'] * $l['quantity'], $lines)) < $coupon->min_order_minor) {
            return $fail(__('Spend at least :amount to use that offer.', ['amount' => $coupon->min_order_minor]));
        }

        $amount = match ($coupon->type) {
            CouponType::Percentage => intdiv($eligible * (int) round((float) $coupon->percent * 100), 10000),
            CouponType::FixedAmount => (int) $coupon->amount_minor,
            CouponType::FreeDelivery => 0,
        };

        if ($coupon->max_discount_minor !== null) {
            $amount = min($amount, (int) $coupon->max_discount_minor);
        }

        return [
            'label' => (string) ($coupon->getAttribute('name') ?: $coupon->code), 'amount_minor' => min($amount, $eligible),
            'coupon_id' => $coupon->id, 'code' => $code ?? $coupon->code, 'customer_id' => $customer?->id,
        ];
    }

    /**
     * @param  list<array{menu_item_id: int, quantity: int, unit: int}>  $lines
     * @param  array<string, mixed>  $rules
     */
    private function eligible(array $lines, array $rules): int
    {
        $products = array_map(intval(...), (array) ($rules['product_ids'] ?? []));
        $categories = array_map(intval(...), (array) ($rules['category_ids'] ?? []));

        if ($products === [] && $categories === []) {
            return array_sum(array_map(fn ($l) => $l['unit'] * $l['quantity'], $lines));
        }

        $categoryOf = MenuItem::query()->whereKey(array_column($lines, 'menu_item_id'))->pluck('menu_category_id', 'id')->all();

        return array_sum(array_map(fn ($l) => in_array($l['menu_item_id'], $products, true) || in_array((int) ($categoryOf[$l['menu_item_id']] ?? 0), $categories, true)
            ? $l['unit'] * $l['quantity'] : 0, $lines));
    }

    /**
     * @param  list<array{menu_item_id: int, quantity: int, unit: int}>  $lines
     * @return array<string, mixed>
     */
    private function gift(int $giftId, ?Customer $customer, array $lines, int $remaining): array
    {
        $gift = LoyaltyGift::query()->with('reward.menuItem')->where('status', 'available')->find($giftId);
        $fail = fn (string $m) => throw ValidationException::withMessages(['giftId' => $m]);

        if ($gift === null || $customer === null || $gift->customer_id !== $customer->id || $gift->reward === null) {
            $fail(__('That gift cannot be used.'));
        }

        if ($gift->valid_until !== null && $gift->valid_until->isPast()) {
            $fail(__('That gift has expired.'));
        }

        $reward = $gift->reward;

        $amount = match ($reward->type) {
            'amount', 'voucher_code' => $reward->value,
            'percent' => intdiv($remaining * $reward->value, 100),
            default => (int) (collect($lines)->firstWhere('menu_item_id', $reward->menu_item_id)['unit'] ?? 0),
        };

        if ($amount <= 0) {
            $fail(__('Add :item to use this reward.', ['item' => $reward->menuItem->name ?? __('the free item')]));
        }

        return ['label' => $reward->name, 'amount_minor' => min($amount, $remaining), 'gift_id' => $gift->id, 'customer_id' => $customer->id];
    }
}
