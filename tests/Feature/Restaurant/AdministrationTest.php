<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Filament\Restaurant\Pages\Backups;
use App\Jobs\ExportRestaurantData;
use App\Models\DataExport;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

it('Administration: owner opens the library and backups, others cannot, backups stay inside the restaurant', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $theirs = $other->run(fn () => DataExport::query()->create(['user_id' => $other->owner->id, 'dataset' => DataExport::EVERYTHING, 'format' => 'zip', 'status' => 'queued']));
    $tenant = withAllModules(restaurant());

    moduleSmoke($tenant, $other, ['storage', 'backups'], [Backups::class => [$theirs]]);

    $manager = staffOf($tenant, TenantRole::Manager->value);
    $this->actingAs($manager)->get(central("manage/{$tenant->slug}/backups"))->assertForbidden();

    Bus::fake();
    inPanel($tenant);
    Livewire::test(Backups::class)->callAction('backup');
    Bus::assertDispatched(ExportRestaurantData::class);
});
