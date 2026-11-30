<?php

declare(strict_types=1);

namespace App\Support\Modules;

/**
 * One module, read from its module.php manifest.
 *
 * @phpstan-type Setting array{type: string, default: mixed, scope?: string, options?: list<string>, min?: int, max?: int}
 * @phpstan-type NavItem array{label: string, route: string, permission?: string, icon?: string}
 */
final readonly class Module
{
    public const array AREAS = ['hub', 'reports', 'settings'];

    public const array CRUD = ['viewAny', 'view', 'create', 'update', 'delete', 'restore', 'export', 'import'];

    /**
     * @param  list<string>  $requires
     * @param  array<string, string>  $permissions  name => 'crud' or 'custom'
     * @param  array<string, list<string>|string>  $grants  role => permission names, or '*'
     * @param  list<NavItem>  $nav
     * @param  array<string, Setting>  $settings
     * @param  list<string>  $widgets
     * @param  list<string>  $reports
     * @param  array<string, string>  $labels  resource => readable plural
     * @param  array<string, string>  $descriptions  permission => readable text
     * @param  array<string, string>  $notifications  event => readable label
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $area,
        public string $group,
        public bool $core,
        public ?string $feature,
        public array $requires,
        public array $permissions,
        public array $grants,
        public array $nav,
        public array $settings,
        public array $widgets,
        public array $reports,
        public array $labels = [],
        public array $descriptions = [],
        public array $notifications = [],
    ) {}

    /** @param array<string, mixed> $manifest */
    public static function fromManifest(array $manifest, string $file): self
    {
        $key = $manifest['key'] ?? null;

        if (! is_string($key) || preg_match('/^[a-z][a-z0-9-]*$/', $key) !== 1) {
            throw new ModuleException("The manifest {$file} needs a lower-case key.");
        }

        $area = $manifest['area'] ?? 'hub';

        if (! in_array($area, self::AREAS, true)) {
            throw new ModuleException("Module {$key} has an unknown area.");
        }

        $permissions = [];

        foreach ((array) ($manifest['permissions'] ?? []) as $name => $kind) {
            if (is_int($name)) {
                $permissions[(string) $kind] = 'custom';
            } else {
                $permissions[$name] = (string) $kind;
            }
        }

        $core = (bool) ($manifest['core'] ?? false);
        $label = (string) ($manifest['label'] ?? $key);

        return new self(
            key: $key,
            label: $label,
            area: $area,
            group: (string) ($manifest['group'] ?? $label),
            core: $core,
            feature: $core ? null : (string) ($manifest['feature'] ?? 'module.'.$key),
            requires: array_values((array) ($manifest['requires'] ?? [])),
            permissions: $permissions,
            grants: (array) ($manifest['grants'] ?? []),
            nav: array_values((array) ($manifest['nav'] ?? [])),
            settings: (array) ($manifest['settings'] ?? []),
            widgets: array_values((array) ($manifest['widgets'] ?? [])),
            reports: array_values((array) ($manifest['reports'] ?? [])),
            labels: (array) ($manifest['labels'] ?? []),
            descriptions: (array) ($manifest['descriptions'] ?? []),
            notifications: (array) ($manifest['notifications'] ?? []),
        );
    }

    /** @return list<string> Every permission name this module defines. */
    public function permissionNames(): array
    {
        $names = [];

        foreach ($this->permissions as $name => $kind) {
            if ($kind === 'crud') {
                foreach (self::CRUD as $ability) {
                    $names[] = "{$name}.{$ability}";
                }
            } else {
                $names[] = $name;
            }
        }

        return $names;
    }
}
