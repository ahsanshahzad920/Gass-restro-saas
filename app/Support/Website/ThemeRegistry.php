<?php

declare(strict_types=1);

namespace App\Support\Website;

use Illuminate\Support\Facades\View;
use RuntimeException;

/**
 * Finds every theme folder under resources/themes. A new folder with a theme.json is a new theme:
 * no core change, no registration.
 */
final class ThemeRegistry
{
    /** @var array<string, Theme>|null */
    private ?array $themes = null;

    /** @return array<string, Theme> */
    public function all(): array
    {
        if ($this->themes !== null) {
            return $this->themes;
        }

        $themes = [];
        foreach (glob(resource_path('themes/*/theme.json')) ?: [] as $file) {
            $path = dirname($file);
            $key = basename($path);
            $json = json_decode((string) file_get_contents($file), true);

            if (preg_match('/^[a-z][a-z0-9-]{1,31}$/', $key) === 1 && is_array($json)) {
                $themes[$key] = Theme::fromJson($key, $path, $json);
                View::addNamespace("theme-{$key}", $path);
            }
        }
        ksort($themes);

        return $this->themes = $themes;
    }

    public function find(?string $key): ?Theme
    {
        return $this->all()[(string) $key] ?? null;
    }

    public function get(?string $key): Theme
    {
        return $this->find($key) ?? $this->default();
    }

    public function default(): Theme
    {
        $themes = $this->all();

        return $themes[Website::DEFAULT_THEME] ?? (reset($themes) ?: throw new RuntimeException('No website theme found in resources/themes.'));
    }
}
