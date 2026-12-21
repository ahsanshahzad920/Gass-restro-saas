<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Events\Orders\KitchenItemChanged;
use App\Events\Orders\OrderPlaced;
use App\Models\Addon;
use App\Models\Branch;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\DiningTable;
use App\Models\LoyaltyGift;
use App\Models\MenuItem;
use App\Models\MenuItemVariation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemAddon;
use App\Models\OrderStatusHistory;
use App\Models\OrderTax;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VoucherCode;
use App\Support\Branches\BusinessDay;
use App\Support\Orders\OrderNumbers;
use App\Support\Printing\Printing;
use App\Support\Settings\TenantSettings;
use App\Support\Tax\TaxEngine;
use App\Support\Tax\TaxLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one way an order is created, for the POS, table QR, website and delivery apps.
 * Every price, option, discount and tax is worked out here, on the server, and copied onto the
 * order so later menu or tax changes never alter it.
 *
 * A line: ['menu_item_id' => int, 'variation_id' => ?int, 'quantity' => int, 'addons' => [addon_id => qty], 'notes' => ?string]
 * Context: table_id, customer_id, customer_name, customer_phone, notes, pos_session_id, created_by_id,
 *          idempotency_key, external_source, external_id, discounts (list of ['label', 'amount_minor', 'coupon_id'?]),
 *          tip_minor, status (default New).
 */
final readonly class PlaceOrder
{
    public function __construct(private OrderNumbers $numbers, private TaxEngine $taxes, private TenantSettings $settings) {}

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $context
     */
    public function handle(Branch $branch, OrderType $type, OrderChannel $channel, array $lines, array $context = []): Order
    {
        if (isset($context['idempotency_key']) && ($existing = Order::query()->where('idempotency_key', $context['idempotency_key'])->first()) !== null) {
            return $existing;
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('Add at least one item.')]);
        }

        $priced = array_map(fn (array $line): array => $this->price($branch, $line), $lines);
        $subtotal = array_sum(array_column($priced, 'total'));
        $discounts = array_values(array_filter((array) ($context['discounts'] ?? []), fn ($d): bool => (int) ($d['amount_minor'] ?? 0) > 0));
        $discount = min($subtotal, array_sum(array_map(fn ($d): int => (int) $d['amount_minor'], $discounts)));
        $this->allocateDiscount($priced, $discount);

        $inclusive = (bool) $this->settings->get('taxes.inclusive');
        $taxed = $this->taxes->calculate(
            array_map(fn (array $p, int $i): TaxLine => new TaxLine((string) $i, $p['total'] - $p['discount'], $p['tax'] ? [$p['tax']->id => TaxEngine::rate((string) $p['tax']->rate)] : []), $priced, array_keys($priced)),
            $inclusive,
            (string) $this->settings->get('taxes.rounding'),
        );

        $tip = max(0, (int) ($context['tip_minor'] ?? 0));
        // Website delivery (Uber Direct): the part of the courier fee the customer pays, outside tax.
        $deliveryFee = max(0, (int) ($context['delivery_fee_minor'] ?? 0));
        $service = max(0, (int) ($context['service_fee_minor'] ?? 0));
        $total = $taxed->gross() + $tip + $deliveryFee + $service;

        return DB::transaction(function () use ($branch, $type, $channel, $context, $priced, $taxed, $subtotal, $discount, $discounts, $inclusive, $tip, $total, $deliveryFee, $service): Order {
            $tenant = tenant();
            $number = (int) Order::query()->lockForUpdate()->max('number') + 1;
            $status = $context['status'] ?? OrderStatus::New;

            $order = new Order;
            $order->forceFill([
                'branch_id' => $branch->id,
                'customer_id' => $context['customer_id'] ?? null,
                'dining_table_id' => $context['table_id'] ?? null,
                'pos_session_id' => $context['pos_session_id'] ?? null,
                'created_by_id' => $context['created_by_id'] ?? null,
                'coupon_id' => $discounts[0]['coupon_id'] ?? null,
                'coupon_code' => $discounts[0]['code'] ?? null,
                'number' => $number,
                'daily_number' => $this->numbers->next($branch),
                'business_date' => BusinessDay::of($branch)->toDateString(),
                'reference' => $this->numbers->reference((string) $this->settings->get('orders.reference_prefix')),
                'idempotency_key' => $context['idempotency_key'] ?? null,
                'external_source' => $context['external_source'] ?? null,
                'external_id' => $context['external_id'] ?? null,
                'type' => $type,
                'channel' => $channel,
                'status' => $status,
                'payment_status' => PaymentStatus::Pending,
                'customer_name' => $context['customer_name'] ?? (isset($context['table_id']) ? __('Table guest') : __('Walk-in')),
                'customer_phone' => $context['customer_phone'] ?? null,
                'customer_email' => $context['customer_email'] ?? null,
                'table_name' => isset($context['table_id']) ? DiningTable::query()->whereKey($context['table_id'])->value('name') : null,
                'currency_code' => $tenant instanceof Tenant ? $tenant->currency_code : 'USD',
                'subtotal_minor' => $subtotal,
                'discount_minor' => $discount,
                // Matches the orders_total check: tax_minor is tax added on top, tax_included_minor is tax inside prices.
                'tax_minor' => $inclusive ? 0 : $taxed->tax(),
                'tax_included_minor' => $inclusive ? $taxed->tax() : 0,
                'delivery_fee_minor' => $deliveryFee,
                'delivery_address' => $context['delivery_address'] ?? null,
                'service_fee_minor' => $service,
                'tip_minor' => $tip,
                'total_minor' => $total,
                'refunded_minor' => 0,
                'notes' => $context['notes'] ?? null,
                'waiter_id' => $context['waiter_id'] ?? null,
                'scheduled_for' => $context['scheduled_for'] ?? null,
                'locale' => app()->getLocale(),
                'placed_at' => now(),
            ])->save();

            foreach ($priced as $i => $p) {
                $line = $taxed->lines[$i];
                $item = new OrderItem;
                $item->forceFill([
                    'order_id' => $order->id,
                    'menu_item_id' => $p['item']->id,
                    'menu_item_variation_id' => $p['variation']?->id,
                    'name' => $p['item']->name,
                    'variation_name' => $p['variation']?->name,
                    'category_name' => $p['item']->menuCategory?->name,
                    'kitchen_station' => $p['item']->kitchen_station,
                    'kitchen_status' => 'new',
                    'quantity' => $p['quantity'],
                    'unit_price_minor' => $p['unit'],
                    'addons_minor' => $p['addons_total'],
                    'discount_minor' => $p['discount'],
                    'tax_rate' => $p['tax'] ? (string) $p['tax']->rate : '0',
                    'tax_id' => $p['tax']?->id,
                    'tax_minor' => $line->taxMinor,
                    'total_minor' => $line->grossMinor,
                    'notes' => $p['notes'],
                ])->save();

                foreach ($p['addons'] as $addon) {
                    (new OrderItemAddon)->forceFill([
                        'order_item_id' => $item->id, 'addon_id' => $addon['addon']->id, 'group_name' => $addon['addon']->addonGroup?->name,
                        'name' => $addon['addon']->name, 'quantity' => $addon['quantity'], 'price_minor' => $addon['addon']->price_minor,
                    ])->save();
                }
            }

            foreach ($taxed->byTax() as $taxId => $amount) {
                $tax = Tax::withTrashed()->find($taxId);
                $taxable = array_sum(array_map(fn ($l) => isset($l->taxes[$taxId]) ? $l->netMinor : 0, $taxed->lines));
                (new OrderTax)->forceFill([
                    'order_id' => $order->id, 'name' => $tax->name ?? '?', 'rate' => $tax !== null ? (string) $tax->rate : '0',
                    'is_inclusive' => $inclusive, 'taxable_minor' => $taxable, 'amount_minor' => $amount,
                ])->save();
            }

            $this->recordRedemptions($order, $discounts);

            (new OrderStatusHistory)->forceFill(['order_id' => $order->id, 'user_id' => $context['created_by_id'] ?? null, 'from_status' => null, 'to_status' => $status])->save();

            DB::afterCommit(fn () => OrderPlaced::dispatch($order));

            return $order;
        });
    }

    /**
     * Adds a new round of items to an order already sent to the kitchen. The new items form their own
     * kitchen ticket (batch), totals and tax are updated, and a paid order owes the difference.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public function addItems(Order $order, array $lines, ?User $by = null): Order
    {
        if ($lines === [] || in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['lines' => __('Items can only be added to an open order.')]);
        }

        $branch = Branch::query()->findOrFail($order->branch_id);
        $priced = array_map(fn (array $line): array => $this->price($branch, $line), $lines);
        $inclusive = (bool) $this->settings->get('taxes.inclusive');
        $taxed = $this->taxes->calculate(
            array_map(fn (array $p, int $i): TaxLine => new TaxLine((string) $i, $p['total'], $p['tax'] ? [$p['tax']->id => TaxEngine::rate((string) $p['tax']->rate)] : []), $priced, array_keys($priced)),
            $inclusive, (string) $this->settings->get('taxes.rounding'),
        );

        $added = DB::transaction(function () use ($order, $priced, $taxed, $inclusive, $by) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $batch = (int) OrderItem::query()->where('order_id', $order->id)->max('batch') + 1;
            $ids = [];

            foreach ($priced as $i => $p) {
                $line = $taxed->lines[$i];
                $item = new OrderItem;
                $item->forceFill([
                    'order_id' => $order->id, 'batch' => $batch, 'menu_item_id' => $p['item']->id, 'menu_item_variation_id' => $p['variation']?->id,
                    'name' => $p['item']->name, 'variation_name' => $p['variation']?->name, 'category_name' => $p['item']->menuCategory?->name,
                    'kitchen_station' => $p['item']->kitchen_station, 'kitchen_status' => 'new', 'quantity' => $p['quantity'], 'unit_price_minor' => $p['unit'],
                    'addons_minor' => $p['addons_total'], 'discount_minor' => 0, 'tax_rate' => $p['tax'] ? (string) $p['tax']->rate : '0', 'tax_id' => $p['tax']?->id,
                    'tax_minor' => $line->taxMinor, 'total_minor' => $line->grossMinor, 'notes' => $p['notes'],
                ])->save();
                foreach ($p['addons'] as $addon) {
                    (new OrderItemAddon)->forceFill(['order_item_id' => $item->id, 'addon_id' => $addon['addon']->id, 'group_name' => $addon['addon']->addonGroup?->name,
                        'name' => $addon['addon']->name, 'quantity' => $addon['quantity'], 'price_minor' => $addon['addon']->price_minor])->save();
                }
                $ids[] = $item->id;
            }

            foreach ($taxed->byTax() as $taxId => $amount) {
                $tax = Tax::withTrashed()->find($taxId);
                $taxable = array_sum(array_map(fn ($l) => isset($l->taxes[$taxId]) ? $l->netMinor : 0, $taxed->lines));
                $row = OrderTax::query()->where('order_id', $order->id)->where('name', $tax->name ?? '?')->where('rate', $tax !== null ? (string) $tax->rate : '0')->first();
                $row !== null
                    ? $row->forceFill(['taxable_minor' => $row->taxable_minor + $taxable, 'amount_minor' => $row->amount_minor + $amount])->save()
                    : (new OrderTax)->forceFill(['order_id' => $order->id, 'name' => $tax->name ?? '?', 'rate' => $tax !== null ? (string) $tax->rate : '0', 'is_inclusive' => $inclusive, 'taxable_minor' => $taxable, 'amount_minor' => $amount])->save();
            }

            $reopen = $order->status === OrderStatus::Ready;
            $order->forceFill([
                'subtotal_minor' => $order->subtotal_minor + array_sum(array_column($priced, 'total')),
                'tax_minor' => $order->tax_minor + ($inclusive ? 0 : $taxed->tax()),
                'tax_included_minor' => $order->tax_included_minor + ($inclusive ? $taxed->tax() : 0),
                'total_minor' => $order->total_minor + $taxed->gross(),
                'status' => $reopen ? OrderStatus::Preparing : $order->status,
                'payment_status' => PaymentStatus::Pending,
            ])->save();
            (new OrderStatusHistory)->forceFill(['order_id' => $order->id, 'user_id' => $by?->id, 'from_status' => $reopen ? OrderStatus::Ready : $order->status, 'to_status' => $order->status, 'note' => __('Round :n added', ['n' => $batch])])->save();

            return [$order, $ids];
        });

        [$order, $ids] = $added;
        KitchenItemChanged::dispatch($order);
        app(Printing::class)->kitchen($order, OrderItem::query()->with('addons')->whereKey($ids)->get());

        return $order;
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function price(Branch $branch, array $line): array
    {
        $item = MenuItem::query()->with(['menuCategory', 'tax', 'addonGroups.addons', 'branches'])->find($line['menu_item_id'] ?? 0);
        $fail = fn (string $message) => throw ValidationException::withMessages(['lines' => $message]);

        if ($item === null || ! $item->is_active) {
            $fail(__('An item is no longer on the menu.'));
        }

        if ($item->sold_out_until?->isFuture()) {
            $fail(__(':item is sold out.', ['item' => $item->name]));
        }

        if ($item->branches->isNotEmpty() && ! $item->branches->contains('id', $branch->id)) {
            $fail(__(':item is not sold at this branch.', ['item' => $item->name]));
        }

        $quantity = max(1, min(99, (int) ($line['quantity'] ?? 1)));
        $variation = isset($line['variation_id']) ? MenuItemVariation::query()->where('menu_item_id', $item->id)->where('is_active', true)->find($line['variation_id']) : null;
        $unit = $variation->price_minor ?? $item->price_minor;
        $chosen = array_filter(array_map(intval(...), (array) ($line['addons'] ?? [])), fn (int $q): bool => $q > 0);
        $addons = [];
        $perUnit = 0;

        foreach ($item->addonGroups as $group) {
            $picked = $group->addons->whereIn('id', array_keys($chosen))->where('is_active', true);
            $count = array_sum(array_map(fn ($a) => $chosen[$a->id], $picked->all()));

            if ($count < $group->min_select || $count > $group->max_select) {
                $fail(__('Choose :min to :max for :group on :item.', ['min' => $group->min_select, 'max' => $group->max_select, 'group' => $group->name, 'item' => $item->name]));
            }

            foreach ($picked as $addon) {
                $qty = min($chosen[$addon->id], $addon->max_quantity);
                $addons[] = ['addon' => $addon->setRelation('addonGroup', $group), 'quantity' => $qty];
                $perUnit += $addon->price_minor * $qty;
            }
        }

        $unknown = array_diff(array_keys($chosen), array_map(fn ($a) => $a['addon']->id, $addons));
        if ($unknown !== [] && Addon::query()->whereKey($unknown)->exists()) {
            $fail(__('An option does not belong to :item.', ['item' => $item->name]));
        }

        return [
            'item' => $item, 'variation' => $variation, 'quantity' => $quantity, 'unit' => $unit, 'addons' => $addons,
            'addons_total' => $perUnit * $quantity, 'total' => ($unit + $perUnit) * $quantity, 'tax' => $item->tax?->is_active ? $item->tax : null,
            'discount' => 0, 'notes' => isset($line['notes']) ? mb_substr((string) $line['notes'], 0, 255) : null,
        ];
    }

    /**
     * Coupons, voucher codes and loyalty rewards used on the order are counted once, with the order.
     *
     * @param  list<array<string, mixed>>  $discounts
     */
    private function recordRedemptions(Order $order, array $discounts): void
    {
        foreach ($discounts as $discount) {
            if (isset($discount['coupon_id'])) {
                CouponRedemption::query()->create(['coupon_id' => $discount['coupon_id'], 'order_id' => $order->id, 'customer_id' => $discount['customer_id'] ?? $order->customer_id, 'discount_minor' => (int) $discount['amount_minor']]);
                Coupon::query()->whereKey($discount['coupon_id'])->increment('used_count');
                if (isset($discount['voucher_code_id'])) {
                    VoucherCode::query()->whereKey($discount['voucher_code_id'])->increment('used_count');
                }
            }

            if (isset($discount['gift_id'])) {
                LoyaltyGift::query()->whereKey($discount['gift_id'])->where('status', 'available')->update(['status' => 'used', 'used_at' => now(), 'order_id' => $order->id]);
            }
        }
    }

    /**
     * Spread an order discount over the lines in proportion to their totals, cents to the largest lines.
     *
     * @param  list<array<string, mixed>>  $priced
     */
    private function allocateDiscount(array &$priced, int $discount): void
    {
        $subtotal = array_sum(array_column($priced, 'total'));

        if ($discount <= 0 || $subtotal <= 0) {
            return;
        }

        $given = 0;
        foreach ($priced as $i => $p) {
            $share = intdiv($p['total'] * $discount, $subtotal);
            $priced[$i]['discount'] = $share;
            $given += $share;
        }

        $order = array_keys($priced);
        usort($order, fn (int $a, int $b): int => $priced[$b]['total'] <=> $priced[$a]['total']);
        foreach ($order as $i) {
            if ($given >= $discount) {
                break;
            }
            if ($priced[$i]['discount'] < $priced[$i]['total']) {
                $priced[$i]['discount']++;
                $given++;
            }
        }
    }
}
