<?php

declare(strict_types=1);

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Support\Facades\File;

it('finds a restaurant by subdomain', function (): void {
    $tenant = restaurant('saffron-table');
    restaurant('harbour-grill');

    $this->followingRedirects()->get(site($tenant))->assertOk()->assertSee('Saffron Table')->assertDontSee('Harbour Grill');
    $this->get('http://SAFFRON-TABLE.'.config('dinein.central_domain').'/order')->assertOk();
});

it('finds a restaurant by a verified custom domain', function (): void {
    $tenant = restaurant('saffron-table');
    $tenant->run(fn () => Domain::factory()->verified()->create(['domain' => 'menu.saffron.com']));

    $this->get('http://menu.saffron.com/order')->assertOk()->assertSee('Saffron Table');
});

it('signs customers in on both addresses of the same restaurant', function (): void {
    $tenant = restaurant('saffron-table');
    $tenant->run(fn () => Domain::factory()->verified()->create(['domain' => 'menu.saffron.com']));
    customerOf($tenant);
    $browser = browser();

    foreach (['http://menu.saffron.com/', site($tenant)] as $base) {
        $browser->post($base.'login', ['email' => 'diner@example.com', 'password' => 'long-password-1'])->assertRedirect('/account');
        $browser->get($base.'account')->assertOk();
    }
});

it('does not serve unverified, unknown or nested hosts', function (): void {
    $tenant = restaurant('saffron-table');
    $tenant->run(fn () => Domain::factory()->create(['domain' => 'menu.saffron.com']));
    $central = config('dinein.central_domain');

    foreach (['menu.saffron.com', 'unknown.com', "nobody.{$central}", "deep.saffron-table.{$central}", "evil-{$central}", '127.0.0.1'] as $host) {
        $this->get("http://{$host}/")->assertNotFound();
    }
});

it('does not serve deleted restaurants', function (): void {
    $tenant = restaurant('saffron-table');
    $tenant->delete();

    $this->get('http://saffron-table.'.config('dinein.central_domain'))->assertNotFound();
});

it('never trusts a forwarded host', function (): void {
    $a = restaurant('saffron-table');
    $b = restaurant('harbour-grill');

    $this->get(site($a, 'order'), ['X-Forwarded-Host' => $b->subdomain()])->assertSee('Saffron Table')->assertDontSee('Harbour Grill');
});

it('shows the platform home on the central domain and redirects www', function (): void {
    $this->get(central())->assertOk()->assertSee('Create your restaurant');
    $this->get('http://www.'.config('dinein.central_domain').'/pricing')->assertRedirect(central('pricing'));
});

it('moves every subdomain when the platform domain changes', function (): void {
    $tenant = restaurant('saffron-table');
    config(['dinein.central_domain' => 'new-platform.test']);

    $this->get('http://saffron-table.new-platform.test/order')->assertOk()->assertSee('Saffron Table');
    expect(Tenant::query()->find($tenant->id)->url())->toBe('http://saffron-table.new-platform.test/');
});

it('hardcodes no platform domain', function (): void {
    $found = [];

    foreach (['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes'] as $directory) {
        if (! is_dir(base_path($directory))) {
            continue;
        }

        foreach (File::allFiles(base_path($directory)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            if (! str_contains($path, '/cache/') && ! str_contains($path, '/build/') && ! str_contains($path, 'public/storage') && preg_match('/dine-?in\.(localhost|com|app|test|io|net)/i', $file->getContents()) === 1) {
                $found[] = $file->getRelativePathname();
            }
        }
    }

    expect($found)->toBe([]);
});

it('answers the certificate check only for hosts we serve', function (): void {
    $tenant = restaurant('saffron-table');
    $tenant->run(fn () => Domain::factory()->verified()->create(['domain' => 'menu.saffron.com']));
    $tenant->run(fn () => Domain::factory()->create(['domain' => 'pending.saffron.com']));
    $ask = fn (string $domain, string $token = 'ask-secret') => $this->get(central("internal/tls-check?token={$token}&domain={$domain}"))->status();

    expect($ask('menu.saffron.com'))->toBe(200)
        ->and($ask($tenant->subdomain()))->toBe(200)
        ->and($ask('pending.saffron.com'))->toBe(404)
        ->and($ask('unknown.com'))->toBe(404)
        ->and($ask('menu.saffron.com', 'wrong'))->toBe(404);

    config(['dinein.tls_ask_token' => null]);
    expect($ask('menu.saffron.com', ''))->toBe(404);
});
