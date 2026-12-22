<?php

declare(strict_types=1);

use App\Filament\Restaurant\Resources\ProductResource\ManageProducts;
use Filament\Actions\CreateAction;
use Livewire\Livewire;

/*
 * #19 "Create & create another" kept the same modal (and its FilePond photo field) mounted, so the
 * second photo upload hung. The Products create action no longer offers "create another".
 */

it('does not offer "create another" on the Products create action', function (): void {
    inPanel(withAllModules(restaurant()));
    $page = Livewire::test(ManageProducts::class)->instance();

    $method = new ReflectionMethod($page, 'getHeaderActions');
    $method->setAccessible(true);
    $create = collect($method->invoke($page))->first(fn ($a): bool => $a instanceof CreateAction);

    expect($create)->not->toBeNull()
        ->and($create->canCreateAnother())->toBeFalse();
})->group('browser');
