<?php

declare(strict_types=1);

use App\Models\User;

/** Log a platform admin into the central panel without impersonating any restaurant. */
function platformAdminBrowser(User $admin)
{
    $browser = browser();
    $browser->post(central('login'), ['email' => $admin->email, 'password' => 'password']);
    $browser->post(central('two-factor-challenge'), ['code' => otp($admin)])->assertRedirect('/dashboard');

    return $browser;
}

beforeEach(function (): void {
    $this->admin = User::factory()->superAdmin()->create();
    $this->tenant = restaurant('saffron-table');
});

it('shows the platform-admin 403 page, not a 500, when a platform admin opens a restaurant back office directly', function (): void {
    $browser = platformAdminBrowser($this->admin);

    $browser->get(central('manage/saffron-table/hub'))
        ->assertStatus(403)
        ->assertSee(__('Back to the platform dashboard'))
        ->assertSee(__('View :name as its owner', ['name' => $this->tenant->name]))
        // The "view as owner" link points at the impersonation entry, the only way in.
        ->assertSee(url('/admin/tenants/'.$this->tenant->ulid), false);
});

it('offers that page for any restaurant back-office URL, not just the hub', function (): void {
    $browser = platformAdminBrowser($this->admin);

    $browser->get(central('manage/saffron-table/orders'))
        ->assertStatus(403)
        ->assertSee(__('Back to the platform dashboard'));
});
