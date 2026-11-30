<?php

declare(strict_types=1);

it('gives every model exactly one owning module in the audit', function (): void {
    $audit = (string) file_get_contents(dirname(__DIR__, 2).'/docs/modules/AUDIT.md');
    $section = str($audit)->after('## Model ownership')->before("\n## ")->toString();

    $owned = [];
    preg_match_all('/^\| [a-z-]+ \| (.+) \|$/m', $section, $rows);
    foreach ($rows[1] as $row) {
        foreach (array_map('trim', explode(',', $row)) as $model) {
            $owned[] = $model;
        }
    }

    $models = array_map(fn (string $file): string => basename($file, '.php'), glob(dirname(__DIR__, 2).'/app/Models/*.php') ?: []);

    expect(array_diff($models, $owned))->toBe([], 'models without an owner')
        ->and(array_diff($owned, $models))->toBe([], 'owners of models that do not exist')
        ->and(array_count_values($owned))->each->toBe(1);
});
