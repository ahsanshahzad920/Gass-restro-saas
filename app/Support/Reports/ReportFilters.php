<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Enums\OrderStatus;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Business days and one branch (or all) for a report. */
final readonly class ReportFilters
{
    public function __construct(public CarbonImmutable $from, public CarbonImmutable $until, public ?int $branchId) {}

    /** @return Builder<Order> Orders in range, cancelled left out. */
    public function orders(bool $withCancelled = false): Builder
    {
        return Order::query()
            ->when(! $withCancelled, fn (Builder $q) => $q->where('status', '!=', OrderStatus::Cancelled))
            ->whereBetween('business_date', [$this->from->toDateString(), $this->until->toDateString()])
            ->when($this->branchId, fn (Builder $q) => $q->where('branch_id', $this->branchId));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} For tables with timestamps instead of business days. */
    public function between(): array
    {
        return [$this->from->startOfDay(), $this->until->endOfDay()];
    }

    /** @return list<string> */
    public function days(): array
    {
        $days = [];
        for ($d = $this->from; $d->lte($this->until) && count($days) < 400; $d = $d->addDay()) {
            $days[] = $d->toDateString();
        }

        return $days;
    }
}
