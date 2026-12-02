<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PlatformPermissionOverride;
use App\Support\Platform\AccessManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Removes temporary per-user permission overrides whose time is up, and logs each one. */
#[Signature('permissions:expire-overrides')]
#[Description('Remove expired temporary platform permission overrides')]
final class ExpirePermissionOverrides extends Command
{
    public function handle(AccessManager $manager): int
    {
        $n = 0;
        foreach (PlatformPermissionOverride::query()->with(['permission', 'user'])->where('expires_at', '<=', now())->get() as $o) {
            $manager->log(null, $o->user, 'user.override_expired', 'Temporary '.$o->effect.' '.$o->permission?->name.' expired for '.$o->user?->email, ['permission' => $o->permission?->name, 'effect' => $o->effect]);
            $o->delete();
            $n++;
        }
        $this->components->info("Expired overrides removed: {$n}");

        return self::SUCCESS;
    }
}
