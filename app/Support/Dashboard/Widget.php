<?php

declare(strict_types=1);

namespace App\Support\Dashboard;

use App\Filament\Restaurant\RestaurantResource;
use Closure;

/**
 * One dashboard tile. Types:
 *  kpi   ['value' => int|float, 'previous' => int|float|null, 'format' => money|number|percent, 'hint' => ?string]
 *  bars  ['labels' => list<string>, 'series' => array<string, list<int>>, 'money' => bool]
 *  split ['parts' => array<string, int>, 'money' => bool]
 *  list  ['rows' => list<array{0: string, 1: string}>, 'empty' => string]
 */
final readonly class Widget
{
    /** @param Closure(DashboardFilters): array<string, mixed> $data */
    public function __construct(
        public string $key,
        public string $label,
        public string $type,
        public Closure $data,
        public int $span = 1,
        public bool $default = false,
        public ?string $module = null,
        public ?string $permission = null,
    ) {}

    public function available(): bool
    {
        return RestaurantResource::moduleOn($this->module) && ($this->permission === null || (auth()->user()?->can($this->permission) ?? false));
    }

    /** @return array<string, mixed> */
    public function resolve(DashboardFilters $filters): array
    {
        return ($this->data)($filters);
    }
}
