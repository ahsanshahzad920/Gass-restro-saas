<?php

declare(strict_types=1);

use App\Exceptions\Tenancy\TenantContextMissing;
use App\Models\Activity;
use App\Models\Media;
use App\Models\MenuCategory;
use App\Models\User;
use App\Support\Media\TenantPathGenerator;
use App\Support\Tenancy\TenantCache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('keeps cache entries apart and empties one restaurant at a time', function (): void {
    $cache = app(TenantCache::class);
    $a = restaurant('saffron-table');
    $b = restaurant('harbour-grill');

    expect(fn () => $cache->remember('menu', 60, fn () => 'x'))->toThrow(TenantContextMissing::class);

    $a->run(fn () => $cache->remember('menu', 60, fn () => 'A'));
    $b->run(fn () => $cache->remember('menu', 60, fn () => 'B'));
    expect($a->run(fn () => $cache->remember('menu', 60, fn () => 'changed')))->toBe('A');

    $a->run(fn () => $cache->flush());
    expect($a->run(fn () => $cache->remember('menu', 60, fn () => 'new')))->toBe('new')
        ->and($b->run(fn () => $cache->remember('menu', 60, fn () => 'changed')))->toBe('B');
});

it('stores media under its restaurant', function (): void {
    Storage::fake('public');
    $tenant = restaurant();

    $media = $tenant->run(fn () => MenuCategory::factory()->create()->addMedia(UploadedFile::fake()->image('dish.jpg'))->toMediaCollection());

    expect($media)->toBeInstanceOf(Media::class)->tenant_id->toBe($tenant->id)
        ->and((new TenantPathGenerator)->getPath($media))->toBe("tenants/{$tenant->id}/{$media->uuid}/");
});

it('tags activity with the active restaurant', function (): void {
    $tenant = restaurant();
    $tenant->run(fn () => activity()->log('inside'));
    activity()->log('outside');

    expect(Activity::query()->where('description', 'inside')->sole()->tenant_id)->toBe($tenant->id)
        ->and(Activity::query()->where('description', 'outside')->sole()->tenant_id)->toBeNull();
});

it('creates a super admin from the command line', function (): void {
    $this->artisan('platform:admin', ['--name' => 'Root', '--email' => 'root@example.com'])
        ->expectsQuestion('Password (12 characters or more)', 'long-password-1')->assertSuccessful();

    expect(User::query()->where('email', 'root@example.com')->sole()->isSuperAdmin())->toBeTrue()
        ->and(User::superAdmins()->count())->toBe(1);
});

it('gives each role exactly its permissions', function (string $role, array $can, array $cannot): void {
    $tenant = restaurant();
    $user = staffOf($tenant, $role);

    $tenant->run(function () use ($user, $can, $cannot): void {
        foreach ($can as $permission) {
            expect($user->can($permission))->toBeTrue($permission);
        }
        foreach ($cannot as $permission) {
            expect($user->can($permission))->toBeFalse($permission);
        }
    });
})->with([
    ['manager', ['staff.manage', 'menu.manage', 'orders.refund'], ['billing.manage', 'payments.manage', 'domains.manage', 'settings.manage']],
    ['kitchen', ['kitchen.use', 'orders.view'], ['orders.manage', 'pos.use', 'reports.view']],
    ['cashier', ['pos.use', 'orders.manage'], ['orders.refund', 'staff.manage']],
    ['waiter', ['tables.manage', 'reservations.manage'], ['menu.manage', 'customers.view']],
]);
