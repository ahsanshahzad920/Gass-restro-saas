<?php

declare(strict_types=1);

namespace App\Support\Modules;

/**
 * Finds every module manifest and orders modules so dependencies come first.
 * It knows nothing about restaurants. TenantModules decides what is on for one.
 */
final class ModuleRegistry
{
    /** @var array<string, Module>|null */
    private ?array $modules = null;

    /** @param list<string> $paths */
    public function __construct(private readonly array $paths) {}

    /** @return array<string, Module> In dependency order. */
    public function all(): array
    {
        return $this->modules ??= $this->sort($this->discover());
    }

    public function get(string $key): Module
    {
        return $this->all()[$key] ?? throw new ModuleException("Unknown module {$key}.");
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /** @return array<string, array<string, mixed>> Setting key => schema, with its module and scope. */
    public function settings(): array
    {
        $settings = [];

        foreach ($this->all() as $module) {
            foreach ($module->settings as $key => $schema) {
                $settings[$key] = ['module' => $module->key] + $schema + ['scope' => 'tenant'];
            }
        }

        return $settings;
    }

    /** @return array<string, Module> */
    private function discover(): array
    {
        $found = [];

        foreach ($this->paths as $path) {
            foreach (glob(rtrim($path, '/\\').'/*/module.php') ?: [] as $file) {
                $manifest = require $file;

                if (! is_array($manifest)) {
                    throw new ModuleException("The manifest {$file} must return an array.");
                }

                /** @var array<string, mixed> $manifest */
                $module = Module::fromManifest($manifest, $file);

                if (isset($found[$module->key])) {
                    throw new ModuleException("Two modules use the key {$module->key}.");
                }

                $found[$module->key] = $module;
            }
        }

        ksort($found);

        return $found;
    }

    /**
     * @param  array<string, Module>  $modules
     * @return array<string, Module>
     */
    private function sort(array $modules): array
    {
        $sorted = [];
        $visiting = [];

        $visit = function (Module $module, array $trail) use (&$visit, &$sorted, &$visiting, $modules): void {
            if (isset($sorted[$module->key])) {
                return;
            }

            if (isset($visiting[$module->key])) {
                throw new ModuleException('Modules depend on each other in a loop: '.implode(' > ', [...$trail, $module->key]).'.');
            }

            $visiting[$module->key] = true;

            foreach ($module->requires as $required) {
                if (! isset($modules[$required])) {
                    throw new ModuleException("Module {$module->key} needs {$required}, which does not exist.");
                }

                if ($module->core && ! $modules[$required]->core) {
                    throw new ModuleException("Core module {$module->key} cannot need the optional module {$required}.");
                }

                $visit($modules[$required], [...$trail, $module->key]);
            }

            unset($visiting[$module->key]);
            $sorted[$module->key] = $module;
        };

        foreach ($modules as $module) {
            $visit($module, []);
        }

        return $sorted;
    }
}
