<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use Database\Seeders\Demo\SportsBarDemo;
use Illuminate\Console\Command;

/**
 * Puts a restaurant on the Sports Bar & Grill theme and fills its sections from the content it has
 * already saved: php artisan website:sportsbar dudleys
 *
 * It rewrites that restaurant's home page sections, so it refuses to run outside local development.
 */
class SeedSportsBar extends Command
{
    protected $signature = 'website:sportsbar {restaurant : Restaurant slug}';

    protected $description = 'Switch a restaurant to the Sports Bar & Grill theme and fill its sections (local only)';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('This command rewrites a restaurant’s home page and only runs locally.');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->where('slug', (string) $this->argument('restaurant'))->first();
        if ($tenant === null) {
            $this->error('Unknown restaurant: '.$this->argument('restaurant'));

            return self::FAILURE;
        }

        $tenant->run(function () use ($tenant): void {
            SportsBarDemo::run();
            activity('website')->event('website.theme')->withProperties(['theme' => 'sportsbar', 'via' => 'console'])->log('Website theme changed');
            $this->info("{$tenant->name} is on the Sports Bar & Grill theme: ".$tenant->url());
        });

        return self::SUCCESS;
    }
}
