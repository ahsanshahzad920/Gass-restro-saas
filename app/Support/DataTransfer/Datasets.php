<?php

declare(strict_types=1);

namespace App\Support\DataTransfer;

use App\Filament\Restaurant\Concerns\Money;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\GiftCard;
use App\Models\Ingredient;
use App\Models\Membership;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Tax;
use App\Support\Branches\LocalTime;
use App\Support\Modules\ModuleException;
use Illuminate\Database\Eloquent\Builder;

/** The exportable tables. Later waves add theirs here. */
final class Datasets
{
    /** @return array<string, Dataset> */
    public static function all(): array
    {
        $sets = [
            self::make('branches', 'Branches', 'branches', fn () => Branch::query()->orderBy('name'), [
                'Name' => fn (Branch $b) => $b->name,
                'Short name' => fn (Branch $b) => $b->slug,
                'Open' => fn (Branch $b) => $b->is_active ? 'yes' : 'no',
                'Phone' => fn (Branch $b) => $b->phone,
                'City' => fn (Branch $b) => $b->city,
                'Timezone' => fn (Branch $b) => $b->timezone,
                'Day ends' => fn (Branch $b) => substr($b->business_day_cutoff, 0, 5),
                'ABN or tax number' => fn (Branch $b) => $b->tax_number,
            ]),
            self::make('staff', 'Staff', 'staff', fn () => Membership::query()->with(['user.roles', 'branches'])->orderBy('id'), [
                'Name' => fn (Membership $m) => $m->user?->name,
                'Email' => fn (Membership $m) => $m->user?->email,
                'Status' => fn (Membership $m) => $m->status->value,
                'Roles' => fn (Membership $m) => $m->user?->roles->pluck('name')->implode(';'),
                'Branches' => fn (Membership $m) => $m->branches->pluck('slug')->implode(';'),
                'Has POS PIN' => fn (Membership $m) => $m->pos_pin !== null ? 'yes' : 'no',
            ]),
            self::make('taxes', 'Taxes', 'taxes', fn () => Tax::query()->orderBy('name'), [
                'Name' => fn (Tax $t) => $t->name,
                'Rate %' => fn (Tax $t) => $t->rate,
                'Included in price' => fn (Tax $t) => $t->is_inclusive ? 'yes' : 'no',
                'Active' => fn (Tax $t) => $t->is_active ? 'yes' : 'no',
            ]),
            self::make('products', 'Products', 'products', fn () => MenuItem::query()->with(['menuCategory', 'tax'])->orderBy('sort'), [
                'Name' => fn (MenuItem $p) => $p->name,
                'Category' => fn (MenuItem $p) => $p->menuCategory?->name,
                'SKU' => fn (MenuItem $p) => $p->sku,
                'Price' => fn (MenuItem $p) => Money::major($p->price_minor),
                'Tax' => fn (MenuItem $p) => $p->tax?->name,
                'On sale' => fn (MenuItem $p) => $p->is_active ? 'yes' : 'no',
            ]),
            self::make('orders', 'Orders', 'orders', fn () => Order::query()->with(['branch', 'customer'])->latest('placed_at'), [
                'Reference' => fn (Order $o) => $o->reference,
                'Number' => fn (Order $o) => $o->daily_number,
                'Business day' => fn (Order $o) => $o->business_date,
                'Branch' => fn (Order $o) => $o->branch?->name,
                'Type' => fn (Order $o) => $o->type->value,
                'Channel' => fn (Order $o) => $o->channel->value,
                'Status' => fn (Order $o) => $o->status->value,
                'Payment' => fn (Order $o) => $o->payment_status->value,
                'Customer' => fn (Order $o) => $o->customer->name ?? $o->customer_name,
                'Subtotal' => fn (Order $o) => Money::major($o->subtotal_minor),
                'Discount' => fn (Order $o) => Money::major($o->discount_minor),
                'Tax' => fn (Order $o) => Money::major($o->tax_minor),
                'Total' => fn (Order $o) => Money::major($o->total_minor),
                'Placed' => fn (Order $o) => LocalTime::of($o->placed_at)?->toDateTimeString(),
            ]),
            self::make('payments', 'Payments', 'payments', fn () => OrderPayment::query()->with('order')->latest('paid_at'), [
                'Order' => fn (OrderPayment $p) => $p->order?->reference,
                'Method' => fn (OrderPayment $p) => $p->method,
                'Status' => fn (OrderPayment $p) => $p->status->value,
                'Amount' => fn (OrderPayment $p) => Money::major($p->amount_minor),
                'Paid' => fn (OrderPayment $p) => LocalTime::of($p->paid_at)?->toDateTimeString(),
            ]),
            self::make('ingredients', 'Ingredients', 'ingredients', fn () => Ingredient::query()->with(['unit', 'levels.branch'])->orderBy('name'), [
                'Ingredient' => fn (Ingredient $i) => $i->name,
                'Unit' => fn (Ingredient $i) => $i->unit?->symbol,
                'Cost per unit' => fn (Ingredient $i) => Money::major($i->cost_minor),
                'Reorder level' => fn (Ingredient $i) => (float) $i->reorder_level,
                'Stock' => fn (Ingredient $i) => $i->levels->map(fn ($l) => $l->branch?->name.': '.(float) $l->quantity)->implode('; '),
            ]),
            self::make('customers', 'Customers', 'customers', fn () => Customer::query()->orderBy('name'), [
                'Name' => fn (Customer $c) => $c->name,
                'Email' => fn (Customer $c) => $c->email,
                'Phone' => fn (Customer $c) => $c->phone,
                'Orders' => fn (Customer $c) => $c->orders_count,
                'Spent' => fn (Customer $c) => Money::major($c->total_spent_minor),
                'Points' => fn (Customer $c) => (int) $c->getAttribute('points_balance'),
                'Accepts offers' => fn (Customer $c) => $c->accepts_marketing ? 'yes' : 'no',
            ]),
            self::make('giftcards', 'Gift cards', 'giftcards', fn () => GiftCard::query()->latest(), [
                'Code' => fn (GiftCard $g) => $g->code,
                'Issued' => fn (GiftCard $g) => Money::major($g->initial_minor),
                'Balance' => fn (GiftCard $g) => Money::major($g->balance_minor),
                'Status' => fn (GiftCard $g) => $g->status,
                'Expires' => fn (GiftCard $g) => $g->expires_on?->toDateString(),
            ]),
        ];

        return array_column(array_map(fn (Dataset $set): array => [$set->key(), $set], $sets), 1, 0);
    }

    public static function get(string $key): Dataset
    {
        return self::all()[$key] ?? throw new ModuleException("Unknown dataset {$key}.");
    }

    /**
     * @param  callable(): Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  array<string, callable>  $columns
     */
    private static function make(string $key, string $label, string $permission, callable $query, array $columns): Dataset
    {
        return new readonly class($key, $label, $permission, $query, $columns) implements Dataset
        {
            /** @param array<string, callable> $columns */
            public function __construct(private string $key, private string $label, private string $permission, private mixed $query, private array $columns) {}

            public function key(): string
            {
                return $this->key;
            }

            public function label(): string
            {
                return __($this->label);
            }

            public function permission(): string
            {
                return $this->permission;
            }

            public function query(): Builder
            {
                return ($this->query)();
            }

            public function columns(): array
            {
                return $this->columns;
            }
        };
    }
}
