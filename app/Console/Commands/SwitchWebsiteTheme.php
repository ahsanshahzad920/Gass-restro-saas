<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\TenantSite;
use App\Support\Website\ThemeRegistry;
use Illuminate\Console\Command;

/** Quick theme switch for testing: php artisan website:theme baobab-table scoop */
class SwitchWebsiteTheme extends Command
{
    protected $signature = 'website:theme {restaurant : Restaurant slug} {key : Theme key}';

    protected $description = 'Switch a restaurant website to another theme (and turn the website on)';

    public function handle(ThemeRegistry $themes): int
    {
        $tenant = Tenant::query()->where('slug', (string) $this->argument('restaurant'))->first();
        $theme = $themes->find((string) $this->argument('key'));

        if ($tenant === null || $theme === null) {
            $this->error('Unknown restaurant or theme. Themes: '.implode(', ', array_keys($themes->all())));

            return self::FAILURE;
        }

        $tenant->run(function () use ($theme): void {
            TenantSite::query()->firstOrCreate([])->update(['theme_key' => $theme->key, 'is_published' => true]);
            activity('website')->event('website.theme')->withProperties(['theme' => $theme->key, 'via' => 'console'])->log('Website theme changed');
        });
        $this->info("{$tenant->name} now uses the {$theme->name} theme: ".$tenant->url());

        return self::SUCCESS;
    }
}
