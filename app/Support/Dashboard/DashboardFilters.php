<?php

declare(strict_types=1);

namespace App\Support\Dashboard;

use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Support\Branches\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The period and branches a dashboard shows, in business days, with the previous period of the
 * same length for "% vs previous".
 */
final readonly class DashboardFilters
{
    public const array PRESETS = ['today', 'yesterday', 'last_7', 'last_30', 'this_month', 'this_year', 'custom'];

    /** @param list<int> $branchIds */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $until,
        public array $branchIds,
    ) {}

    /** @param list<int> $branchIds */
    public static function make(string $preset, ?string $from, ?string $until, array $branchIds): self
    {
        $branch = Branch::query()->whereKey($branchIds[0] ?? 0)->first() ?? Branch::query()->where('is_default', true)->first();
        $today = $branch !== null ? BusinessDay::of($branch) : CarbonImmutable::today();

        [$start, $end] = match ($preset) {
            'yesterday' => [$today->subDay(), $today->subDay()],
            'last_7' => [$today->subDays(6), $today],
            'last_30' => [$today->subDays(29), $today],
            'this_month' => [$today->startOfMonth(), $today],
            'this_year' => [$today->startOfYear(), $today],
            'custom' => [CarbonImmutable::parse($from ?? $today->toDateString()), CarbonImmutable::parse($until ?? $today->toDateString())],
            default => [$today, $today],
        };

        return new self($start->min($end), $end->max($start), $branchIds);
    }

    public function previous(): self
    {
        $days = (int) $this->from->diffInDays($this->until) + 1;

        return new self($this->from->subDays($days), $this->from->subDay(), $this->branchIds);
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->until) + 1;
    }

    /** @return Builder<Order> Orders in the period, cancelled ones left out. */
    public function orders(): Builder
    {
        return Order::query()
            ->where('status', '!=', OrderStatus::Cancelled)
            ->whereBetween('business_date', [$this->from->toDateString(), $this->until->toDateString()])
            ->whereIn('branch_id', $this->branchIds);
    }

    public function key(): string
    {
        return $this->from->toDateString().'|'.$this->until->toDateString().'|'.implode(',', $this->branchIds);
    }
}
