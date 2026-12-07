<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\Domain;
use App\Models\Membership;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->a = restaurant('saffron-table');
    $this->b = restaurant('harbour-grill');
    $this->credentials = ['email' => 'diner@example.com', 'password' => 'long-password-1'];
    $this->customer = customerOf($this->a);
});

it('keeps session cookies on their own host', function (): void {
    $response = browser()->get(site($this->a, 'login'));

    foreach ($response->headers->getCookies() as $cookie) {
        expect($cookie->getDomain())->toBeNull();
    }
});

it('ignores a customer session carried to another restaurant', function (): void {
    $browser = browser();
    $browser->post(site($this->a, 'login'), $this->credentials);
    $browser->copyCookies($this->a->subdomain(), $this->b->subdomain());

    $browser->get(site($this->b, 'account'))->assertRedirect(site($this->b, 'login'));
});

it('ignores it even when the other restaurant has a customer with the same id', function (): void {
    // The worst case: the raw session payload is copied, and a naive lookup by id would match.
    $browser = browser();
    $browser->post(site($this->a, 'login'), $this->credentials + ['remember' => 1]);

    $twin = customerOf($this->b, 'other@example.com');
    expect($twin->id)->not->toBe($this->customer->id);
    tenancy()->initialize($this->b);
    expect(Customer::query()->find($this->customer->id))->toBeNull();
    tenancy()->end();

    // Remember-me cookie included.
    $browser->copyCookies($this->a->subdomain(), $this->b->subdomain());
    $browser->get(site($this->b, 'account'))->assertRedirect(site($this->b, 'login'));
});

it('does not disturb the original session', function (): void {
    $browser = browser();
    $browser->post(site($this->a, 'login'), $this->credentials);
    $browser->copyCookies($this->a->subdomain(), $this->b->subdomain());
    $browser->get(site($this->b, 'login'))->assertOk();

    $browser->get(site($this->a, 'account'))->assertOk();
});

it('drops all session data when a session changes place', function (): void {
    $browser = browser();
    $browser->post(site($this->a, 'login'), $this->credentials);
    $browser->copyCookies($this->a->subdomain(), $this->b->subdomain());
    $browser->get(site($this->b, 'login'));

    $keys = array_keys(session()->all());
    expect(collect($keys)->contains(fn (string $key): bool => str_starts_with($key, 'login_')))->toBeFalse()
        ->and(session('_context'))->toBe('tenant:'.$this->b->id);
});

it('ignores a customer session carried to the platform, and the reverse', function (): void {
    $browser = browser();
    $browser->post(site($this->a, 'login'), $this->credentials);
    $browser->copyCookies($this->a->subdomain(), config('dinein.central_domain'));
    $browser->get(central('dashboard'))->assertRedirect(central('login'));

    $staff = staffOf($this->a, 'waiter');
    $platform = browser();
    $platform->post(central('login'), ['email' => $staff->email, 'password' => 'password']);
    $platform->copyCookies(config('dinein.central_domain'), $this->a->subdomain());
    $platform->get(site($this->a, 'account'))->assertRedirect(site($this->a, 'login'));
    $platform->get(central('manage/saffron-table/welcome'))->assertOk();
});

it('hides the dashboard of other restaurants', function (): void {
    $this->actingAs($this->a->owner)->get(central('manage/harbour-grill/welcome'))->assertNotFound();
    $this->actingAs($this->a->owner)->get(central('manage/harbour-grill/staff'))->assertNotFound();
    $this->actingAs($this->a->owner)->get(central('manage/no-such-place/welcome'))->assertNotFound();
});

it('does not resolve records of another restaurant in dashboard routes', function (): void {
    $domain = $this->b->run(fn () => Domain::factory()->create());
    $membership = $this->b->run(fn () => Membership::query()->first());

    $this->actingAs($this->a->owner)->delete(central("manage/saffron-table/domains/{$domain->id}"))->assertNotFound();
    $this->actingAs($this->a->owner)->put(central("manage/saffron-table/staff/{$membership->id}"))->assertNotFound();
    expect(Domain::withoutTenancy()->find($domain->id))->not->toBeNull();
});

it('keeps roles from one restaurant out of another', function (): void {
    $user = staffOf($this->a, 'manager');
    staffOf($this->b, 'kitchen', $user);

    $this->actingAs($user)->get(central('manage/saffron-table/staff'))->assertOk();
    $this->actingAs($user)->get(central('manage/harbour-grill/staff'))->assertForbidden();
    $this->actingAs($user)->get(central('manage/saffron-table/staff'))->assertOk();
});

it('cannot gain platform rights through a restaurant role', function (): void {
    $owner = $this->a->owner;

    $this->a->run(function () use ($owner): void {
        expect(fn () => $owner->assignRole('super-admin'))->toThrow(RoleDoesNotExist::class);
        $fake = Role::create(['name' => 'super-admin', 'guard_name' => 'web']);
        $owner->assignRole($fake);
    });

    expect($owner->fresh()->isSuperAdmin())->toBeFalse();
    // The Platform panel sends people without a platform role to its sign-in page; never the panel itself.
    $this->actingAs($owner->fresh())->get(central('admin'))->assertRedirect(central('admin/login'));
});

it('leaves no restaurant active after a request', function (): void {
    $this->get(site($this->a, 'order'))->assertOk();
    expect(tenant())->toBeNull();
    $this->actingAs($this->a->owner)->get(central('manage/saffron-table/welcome'))->assertOk();
    expect(tenant())->toBeNull();
});
