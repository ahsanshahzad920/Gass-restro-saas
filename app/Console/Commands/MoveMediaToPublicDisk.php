<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Media;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Moves a restaurant's pictures off the private disk and onto the one the web server serves.
 *
 * Website media used to land wherever the back office happened to default to, which was the private
 * disk: the admin could see it, because the admin signs its links, and every public page showed a
 * broken image. This walks the media rows, copies each file (and its conversions and responsive
 * copies) to the public disk, points the row at it and deletes the originals.
 *
 *   php artisan media:move-to-public-disk --pretend
 *   php artisan media:move-to-public-disk --tenant=all
 */
class MoveMediaToPublicDisk extends Command
{
    protected $signature = 'media:move-to-public-disk
        {--tenant=all : A restaurant slug, or "all"}
        {--from=local : The disk to move files off}
        {--pretend : List what would move and change nothing}';

    protected $description = 'Move website media from the private disk to the public one';

    public function handle(): int
    {
        $to = (string) config('dinein.media_disk', 'public');
        $from = (string) $this->option('from');
        $pretend = (bool) $this->option('pretend');

        if ($from === $to) {
            $this->error("Nothing to do: --from and the media disk are both \"{$to}\".");

            return self::FAILURE;
        }

        // Media rows carry their own tenant_id and are not scoped by tenancy, so they are read once
        // here rather than per restaurant -- otherwise every row is handled as many times as there
        // are restaurants.
        $slug = (string) $this->option('tenant');
        $query = Media::query()->where(fn ($q) => $q->where('disk', $from)->orWhere('conversions_disk', $from));

        if ($slug !== 'all') {
            $tenant = Tenant::query()->where('slug', $slug)->first();
            if ($tenant === null) {
                $this->error('No restaurant matches '.$slug);

                return self::FAILURE;
            }
            $query->where('tenant_id', $tenant->getTenantKey());
        }

        $media = $query->orderBy('id')->get();
        if ($media->isEmpty()) {
            $this->info("Nothing on the \"{$from}\" disk to move.");

            return self::SUCCESS;
        }

        $moved = $failed = 0;
        foreach ($media as $item) {
            if ($pretend) {
                $this->line("  would move #{$item->id} {$item->collection_name}/{$item->file_name}");
                $moved++;

                continue;
            }
            try {
                $this->move($item, $from, $to);
                $this->line("  moved #{$item->id} {$item->collection_name}/{$item->file_name}");
                $moved++;
            } catch (Throwable $e) {
                report($e);
                $this->error("  #{$item->id} {$item->file_name}: ".$e->getMessage());
                $failed++;
            }
        }

        $this->info($pretend
            ? "{$moved} file(s) would move to the \"{$to}\" disk."
            : "{$moved} file(s) now on the \"{$to}\" disk".($failed > 0 ? ", {$failed} failed." : '.'));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Copy one media row's whole folder across, then point the row at the new disk.
     *
     * The folder is read from the row itself rather than guessed: this application stores media
     * under tenants/{tenant}/{uuid}/, not under the media id, and that folder holds the original,
     * its conversions and its responsive copies together.
     */
    private function move(Media $item, string $from, string $to): void
    {
        $source = Storage::disk($from);
        $target = Storage::disk($to);
        $folder = str_replace(DIRECTORY_SEPARATOR, '/', dirname($item->getPathRelativeToRoot()));

        if ($folder === '' || $folder === '.' || ! $source->directoryExists($folder)) {
            throw new RuntimeException("Nothing to move: {$folder} is not on the {$from} disk.");
        }

        $files = $source->allFiles($folder);
        if ($files === []) {
            throw new RuntimeException("Nothing to move: {$folder} is empty.");
        }

        foreach ($files as $path) {
            if ($target->exists($path)) {
                continue;
            }
            $stream = $source->readStream($path);
            if ($stream === null) {
                throw new RuntimeException("Could not read {$path}");
            }
            if ($target->writeStream($path, $stream) === false) {
                throw new RuntimeException("Could not write {$path} to the {$to} disk");
            }
        }

        // Only once every file is readable on the new disk is the row moved and the old copy dropped.
        $item->forceFill(['disk' => $to, 'conversions_disk' => $to])->saveQuietly();
        $source->deleteDirectory($folder);
    }
}
