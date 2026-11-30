<?php

declare(strict_types=1);

namespace App\Support\Modules;

/** Readable text for permissions, grouped by module, for the role editor. */
final readonly class PermissionLabels
{
    private const array ABILITIES = [
        'viewAny' => 'See the list of :resource',
        'view' => 'Open :resource',
        'create' => 'Add :resource',
        'update' => 'Change :resource',
        'delete' => 'Delete :resource',
        'restore' => 'Bring back deleted :resource',
        'export' => 'Export :resource',
        'import' => 'Import :resource',
    ];

    public function __construct(private ModuleRegistry $registry) {}

    /** @return array<string, array<string, string>> Module label => permission => description */
    public function grouped(): array
    {
        $groups = [];

        foreach ($this->registry->all() as $module) {
            foreach ($module->permissionNames() as $name) {
                $groups[__($module->label)][$name] = $this->describe($module, $name);
            }
        }

        return $groups;
    }

    public function describe(Module $module, string $name): string
    {
        if (isset($module->descriptions[$name])) {
            return __($module->descriptions[$name]);
        }

        $resource = substr($name, 0, (int) strrpos($name, '.'));
        $ability = substr($name, (int) strrpos($name, '.') + 1);
        $label = $module->labels[$resource] ?? str_replace(['.', '-', '_'], ' ', $resource);

        return isset(self::ABILITIES[$ability]) ? __(self::ABILITIES[$ability], ['resource' => __($label)]) : $name;
    }
}
