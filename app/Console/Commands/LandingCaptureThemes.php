<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\LandingSection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Fresh screenshots for the landing page: the three theme demos (above the fold + full page), the online
 * ordering page, the POS, the kitchen display and QR table ordering on a phone. Starts its own local
 * server with the browser-test sign-in, runs tools/capture-landing.mjs, saves WebP files on the public
 * disk (landing/*.webp) and links them to the hero, Templates and Showcase sections of the landing CMS.
 * Local only: it needs the demo data and Edge.
 */
#[Signature('landing:capture-themes {--port=8011 : Port for the temporary server}')]
#[Description('Screenshot the demo restaurants and app screens for the landing page and link them in the CMS')]
final class LandingCaptureThemes extends Command
{
    /** Theme key => demo restaurant slug. */
    private const array DEMOS = ['heritage' => 'saffron-house', 'dessert' => 'sweet-swirl', 'fastfood' => 'stackd-burgers'];

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->components->error('Runs in the local environment only.');

            return self::FAILURE;
        }

        $port = (int) $this->option('port');
        $token = (string) (Tenant::query()->where('slug', 'baobab-table')->first()?->run(fn () => DiningTable::query()->whereNotNull('qr_token')->value('qr_token')) ?? '');

        $server = new Process([PHP_BINARY, 'artisan', 'serve', '--host=127.0.0.1', '--port='.$port], base_path(), ['DINEIN_BROWSER_LOGIN' => 'true', 'PHP_CLI_SERVER_WORKERS' => '4']);
        $server->start();
        $restore = $this->stageKitchen();

        try {
            if (! $this->waitFor($port)) {
                $this->components->error('The temporary server did not start: '.$server->getErrorOutput());

                return self::FAILURE;
            }

            $this->components->info('Capturing screenshots (about a minute)…');
            $capture = new Process(['node', 'tools/capture-landing.mjs', (string) $port, storage_path('app/public/landing'), $token], base_path(), null, null, 900);
            $capture->run();
            if (! $capture->isSuccessful()) {
                $this->components->error(trim($capture->getErrorOutput()) ?: 'Capture failed.');

                return self::FAILURE;
            }
        } finally {
            $server->stop(3);
            $restore();
        }

        $lines = array_filter(explode("\n", trim($capture->getOutput())));
        /** @var array<string, string> $files */
        $files = (array) json_decode((string) end($lines), true);
        $this->link($files);

        $this->table(['Screenshot', 'File'], array_map(fn (string $k, string $v): array => [$k, 'storage/app/public/'.$v], array_keys($files), $files));

        return self::SUCCESS;
    }

    /** @param array<string, string> $files */
    private function link(array $files): void
    {
        $hero = LandingSection::query()->where('key', 'hero')->first();
        if ($hero !== null && isset($files['theme-heritage'])) {
            $hero->forceFill(['content' => ['image' => $files['theme-heritage']] + $hero->content])->save();
        }

        $templates = LandingSection::query()->where('key', 'templates')->first();
        if ($templates !== null) {
            $content = $templates->content;
            $content['items'] = array_map(function (array $item) use ($files): array {
                $key = $item['key'] ?? '';
                if (isset(self::DEMOS[$key], $files["theme-{$key}"])) {
                    $item['image'] = $files["theme-{$key}"];
                    $item['image_2'] = $files["theme-{$key}-full"] ?? null;
                    $item['url'] = Tenant::query()->where('slug', self::DEMOS[$key])->first()?->url();
                }

                return $item;
            }, $content['items'] ?? []);
            $templates->forceFill(['content' => $content])->save();
        }

        $showcase = LandingSection::query()->where('key', 'showcase')->first();
        if ($showcase !== null) {
            $map = ['ordering' => ['app-ordering', null], 'pos' => ['app-pos', 'app-kds'], 'qr' => ['app-qr', null]];
            $content = $showcase->content;
            $content['items'] = array_map(function (array $item) use ($files, $map): array {
                [$one, $two] = $map[$item['key'] ?? ''] ?? [null, null];
                if ($one !== null && isset($files[$one])) {
                    $item['image'] = $files[$one];
                    $item['image_2'] = $two !== null ? ($files[$two] ?? null) : null;
                }

                return $item;
            }, $content['items'] ?? []);
            $showcase->forceFill(['content' => $content])->save();
        }
    }

    /**
     * The kitchen display only shows today's open tickets. Five recent demo orders at Baobab Table are put
     * on the screen (new, preparing, ready) for the screenshot and put back exactly as they were afterwards.
     *
     * @return \Closure(): void
     */
    private function stageKitchen(): \Closure
    {
        $tenant = Tenant::query()->where('slug', 'baobab-table')->first();
        if ($tenant === null) {
            return fn () => null;
        }

        $saved = $tenant->run(function (): array {
            $branch = Branch::query()->where('is_default', true)->value('id');
            $orders = Order::query()->where('branch_id', $branch)->where('status', OrderStatus::Completed)->has('items')->latest('placed_at')->limit(5)->get();
            $saved = [];
            foreach ($orders->values() as $i => $order) {
                $saved[$order->id] = ['status' => $order->getRawOriginal('status'), 'placed_at' => $order->getRawOriginal('placed_at'), 'items' => OrderItem::query()->where('order_id', $order->id)->pluck('kitchen_status', 'id')->all()];
                $status = [OrderStatus::New, OrderStatus::New, OrderStatus::Preparing, OrderStatus::Preparing, OrderStatus::Ready][$i];
                Order::query()->whereKey($order->id)->update(['status' => $status, 'placed_at' => now()->subMinutes(2 + $i * 4)]);
                OrderItem::query()->where('order_id', $order->id)->update(['kitchen_status' => match ($status) {
                    OrderStatus::New => 'new', OrderStatus::Preparing => 'preparing', default => 'ready'
                }]);
            }

            return $saved;
        });

        return fn () => $tenant->run(function () use ($saved): void {
            foreach ($saved as $id => $row) {
                Order::query()->whereKey($id)->update(['status' => $row['status'], 'placed_at' => $row['placed_at']]);
                foreach ($row['items'] as $itemId => $kitchen) {
                    OrderItem::query()->whereKey($itemId)->update(['kitchen_status' => $kitchen]);
                }
            }
        });
    }

    private function waitFor(int $port): bool
    {
        for ($i = 0; $i < 40; $i++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.5);
            if ($socket !== false) {
                fclose($socket);

                return true;
            }
            usleep(250_000);
        }

        return false;
    }
}
