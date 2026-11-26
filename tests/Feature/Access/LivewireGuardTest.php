<?php

declare(strict_types=1);

use App\Actions\Security\ResetTwoFactor;
use App\Models\User;
use Tests\Support\Browser;

function livewireCall(Browser $browser, string $origin, string $snapshot)
{
    return $browser->send('POST', $origin.ltrim(app('livewire')->getUpdateUri(), '/'), [
        'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]],
    ], ['HTTP_X_LIVEWIRE' => '1', 'CONTENT_TYPE' => 'application/json']);
}

beforeEach(function (): void {
    $this->admin = User::factory()->superAdmin()->create();
    $this->browser = browser();
    $this->browser->post(central('login'), ['email' => $this->admin->email, 'password' => 'password']);
    $this->browser->post(central('two-factor-challenge'), ['code' => otp($this->admin)]);
    $html = $this->browser->get(central('styleguide/panel/orders'))->assertOk()->getContent();
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $found);
    $this->snapshot = collect($found[1])->map(fn (string $s): string => html_entity_decode($s, ENT_QUOTES))
        ->first(fn (string $s): bool => str_contains($s, 'styleguide\/panel\/orders') && str_contains($s, 'Charcoal'));
});

it('lets the page talk to the server while access lasts', function (): void {
    livewireCall($this->browser, central(), $this->snapshot)->assertOk();
});

it('refuses a Livewire call once access is gone', function (Closure $lose): void {
    $lose($this->admin);

    expect(livewireCall($this->browser, central(), $this->snapshot)->status())->toBeIn([302, 404]);
})->with([
    'role removed' => [fn (User $admin) => $admin->platformRoles()->detach()],
    'deactivated' => [fn (User $admin) => $admin->forceFill(['deactivated_at' => now()])->save()],
    'two-factor reset' => [fn (User $admin) => app(ResetTwoFactor::class)->handle($admin, 'Lost phone')],
]);

it('refuses a Livewire call from someone else or another host', function (): void {
    livewireCall(browser(), central(), $this->snapshot)->assertNotFound();

    $tenant = restaurant();
    $this->browser->copyCookies(config('dinein.central_domain'), $tenant->subdomain());
    expect(livewireCall($this->browser, site($tenant), $this->snapshot)->status())->toBe(404);
});
