<?php

declare(strict_types=1);

namespace App\Support\DataTransfer;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One exportable table. The query runs inside the restaurant, so the tenant scope applies.
 */
interface Dataset
{
    public function key(): string;

    public function label(): string;

    /** The permission prefix, for example "branches" for branches.export. */
    public function permission(): string;

    /** @return Builder<covariant Model> */
    public function query(): Builder;

    /** @return array<string, callable(mixed): (string|int|float|bool|null)> Heading => value */
    public function columns(): array;
}
