<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Models\Tenant;
use Illuminate\Http\Response;

/** The page shown instead of a bare 403 when a back-office page belongs to a module outside the plan. */
final class ModuleUpgrade
{
    public static function response(string $module): Response
    {
        $label = rescue(fn () => __(app(ModuleRegistry::class)->get($module)->label), $module, false);
        $tenant = tenant();
        $billing = $tenant instanceof Tenant && (auth()->user()?->can('billing.manage') ?? false)
            ? url('manage/'.$tenant->getAttribute('slug').'/billing') : null;

        return response()->view('errors.module-upgrade', ['label' => $label, 'billing' => $billing], 403);
    }
}
