<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Platform\AccessManager;
use App\Support\Platform\PermissionRegistry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Creates the Platform permissions the code offers, marks vanished ones orphaned and clears the cache. Runs after migrate. */
#[Signature('permissions:sync {--list : Print every permission}')]
#[Description('Sync Platform panel permissions from the code (resources, pages, widgets, custom actions)')]
final class SyncPlatformPermissions extends Command
{
    public function handle(AccessManager $manager, PermissionRegistry $registry): int
    {
        $result = $manager->syncPermissions();

        if ($this->option('list')) {
            $this->table(['Permission', 'Label', 'Sensitive'], array_map(fn (array $p): array => [$p['key'], $registry->label($p['key']), $p['sensitive'] ? 'yes' : ''], array_values($registry->all())));
        }
        $this->components->info(sprintf('%d permissions: %d created, %d restored, %d marked orphaned.', count($registry->keys()), $result['created'], $result['restored'], $result['orphaned']));

        return self::SUCCESS;
    }
}
