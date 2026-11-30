<?php

declare(strict_types=1);

namespace App\Support\Modules;

/** A job or listener that belongs to a module and must not run while that module is off. */
interface ModuleAware
{
    public function module(): string;
}
