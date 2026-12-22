<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Livewire\Livewire;

/*
 * #18 Every restaurant resource's list page must mount, and every resource that offers "Create" must
 * build its create form without error. This is a wide net: it catches a broken table query or a broken
 * form schema on any of the ~58 resources at once, rather than one hand-written test per resource.
 */

it('mounts every resource list page and opens every create form', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);

    $resources = Filament::getPanel('restaurant')->getResources();
    $pageFailures = [];
    $createFailures = [];

    foreach ($resources as $resource) {
        $pages = $resource::getPages();
        $index = $pages['index'] ?? reset($pages);
        $pageClass = $index?->getPage();
        if ($pageClass === null) {
            continue;
        }

        try {
            $component = Livewire::test($pageClass);
            $component->assertOk();
        } catch (\Throwable $e) {
            $pageFailures[class_basename($resource)] = $e->getMessage();

            continue; // can't test create if the page itself is broken
        }

        // Create form: only the resources that actually offer it, mounted on the list page's action.
        if (! $resource::canCreate()) {
            continue;
        }
        try {
            $component->mountAction('create')->assertHasNoActionErrors();
        } catch (\Throwable $e) {
            $createFailures[class_basename($resource)] = $e->getMessage();
        }
    }

    expect($pageFailures)->toBe([], 'List pages that failed to mount: '.json_encode($pageFailures, JSON_PRETTY_PRINT))
        ->and($createFailures)->toBe([], 'Create forms that failed to open: '.json_encode($createFailures, JSON_PRETTY_PRINT));
})->group('browser');
