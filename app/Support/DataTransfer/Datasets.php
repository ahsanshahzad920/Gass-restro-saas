<?php

declare(strict_types=1);

namespace App\Support\DataTransfer;

use App\Models\Branch;
use App\Models\Membership;
use App\Models\MenuItem;
use App\Models\Tax;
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
                'Price' => fn (MenuItem $p) => $p->price_minor / 100,
                'Tax' => fn (MenuItem $p) => $p->tax?->name,
                'On sale' => fn (MenuItem $p) => $p->is_active ? 'yes' : 'no',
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
