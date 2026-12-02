<?php

declare(strict_types=1);

namespace App\Support\Settings;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

final class PlatformSettings
{
    private const string CACHE_KEY = 'platform-settings';

    public function requiresRestaurantApproval(): bool
    {
        return $this->get('restaurants.require_approval') === '1';
    }

    public function setRequiresRestaurantApproval(bool $required): void
    {
        $this->set('restaurants.require_approval', $required ? '1' : '0');
    }

    public function get(string $path, ?string $default = null): ?string
    {
        /** @var array<string, string|null> $all */
        $all = Cache::rememberForever(self::CACHE_KEY, fn (): array => Setting::query()
            ->where('is_encrypted', false)
            ->get()
            ->mapWithKeys(fn (Setting $setting): array => ["{$setting->group}.{$setting->key}" => $setting->value])
            ->all());

        return $all[$path] ?? $default;
    }

    public function set(string $path, ?string $value): void
    {
        [$group, $key] = explode('.', $path, 2);
        $before = $this->get($path);
        if ($before === $value) {
            return;
        }
        $secret = preg_match('/secret|password|maps_key|token/', $path) === 1;
        activity('platform')->causedBy(auth()->user())->event('settings.changed')
            ->withProperties(['setting' => $path, 'before' => $secret ? '(hidden)' : $before, 'after' => $secret ? '(changed)' : $value])
            ->log($secret ? 'Changed '.$path : 'Changed setting '.$path);

        Setting::query()->updateOrCreate(['group' => $group, 'key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }
}
