<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;

function localEnvironment(): void
{
    app()->detectEnvironment(fn (): string => 'local');
}

it('is open on a local machine', function (): void {
    localEnvironment();
    $this->get(central('styleguide'))->assertOk()->assertSee('Foundations');
});

it('is open to super admins elsewhere', function (): void {
    $this->actingAs(User::factory()->superAdmin()->create())->get(central('styleguide'))->assertOk();
});

it('does not exist for anyone else', function (Closure $who): void {
    $user = $who();

    if ($user !== null) {
        $this->actingAs($user);
    }

    $this->get(central('styleguide'))->assertNotFound();
})->with([
    'guest' => [fn () => null],
    'owner' => [fn () => restaurant()->owner],
    'staff' => [fn () => staffOf(restaurant(), 'manager')],
    'super admin without two-factor' => [function (): User {
        $user = User::factory()->create();
        $user->makeSuperAdmin();

        return $user;
    }],
    'deactivated super admin' => [fn () => User::factory()->superAdmin()->create(['deactivated_at' => now()])],
]);

it('does not exist on restaurant websites', function (): void {
    localEnvironment();
    $this->get(site(restaurant(), 'styleguide'))->assertNotFound();
});

it('does not exist while viewing as a restaurant', function (): void {
    $admin = User::factory()->superAdmin()->create();
    $tenant = restaurant();
    $browser = browser();
    $browser->post(central('login'), ['email' => $admin->email, 'password' => 'password']);
    $browser->post(central('two-factor-challenge'), ['code' => otp($admin)]);
    $browser->post(central('user/confirm-password'), ['password' => 'password']);
    $browser->post(central("admin/restaurants/{$tenant->ulid}/impersonate"), ['reason' => 'Support ticket']);

    $browser->get(central('styleguide'))->assertNotFound();
});

it('guards the Filament page in the same way', function (): void {
    $this->get(central('styleguide/panel/orders'))->assertNotFound();
    $this->actingAs(restaurant()->owner)->get(central('styleguide/panel/orders'))->assertNotFound();
    $this->get(site(Tenant::query()->sole(), 'styleguide/panel/orders'))->assertNotFound();
});

it('renders every page', function (string $page): void {
    localEnvironment();
    $this->get(central("styleguide/{$page}"))->assertOk();
})->with(['foundations', 'components', 'menu', 'orders', 'charts']);

it('ignores unsafe branding values and unknown pages', function (): void {
    localEnvironment();
    $this->get(central('styleguide/menu?primary='.urlencode('fff}</style><script>').'&preset=../../etc'))->assertOk()->assertDontSee('</style><script>', false);
    $this->get(central('styleguide/nothing'))->assertNotFound();
});
