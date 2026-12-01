<?php

declare(strict_types=1);

use App\Enums\DomainDnsStatus;
use App\Jobs\CheckCustomDomain;
use App\Models\Domain;
use App\Notifications\CustomDomainStatusChanged;
use App\Support\Dns\DnsResolver;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Notification::fake();
    $this->dns = new class implements DnsResolver
    {
        public array $txt = [];

        public array $cname = [];

        public array $addresses = [];

        public function txt(string $host): array
        {
            return $this->txt[$host] ?? [];
        }

        public function cname(string $host): array
        {
            return $this->cname[$host] ?? [];
        }

        public function addresses(string $host): array
        {
            return $this->addresses[$host] ?? [];
        }
    };
    $this->app->instance(DnsResolver::class, $this->dns);
    $this->tenant = restaurant('saffron-table');
});

function claimDomain($tenant, string $name = 'menu.saffron.com'): Domain
{
    return $tenant->run(fn () => Domain::factory()->create(['domain' => $name]));
}

function check(Domain $domain): Domain
{
    CheckCustomDomain::dispatchSync($domain->id);

    return Domain::withoutTenancy()->find($domain->id);
}

function publish(Domain $domain): void
{
    test()->dns->txt[$domain->txtName()][] = $domain->verification_token;
    test()->dns->cname[$domain->domain] = [config('dinein.dns.cname_target')];
}

it('shows the records to create', function (): void {
    Queue::fake();
    $this->actingAs($this->tenant->owner)->post(central('dashboard/saffron-table/domains'), ['domain' => 'Menu.Saffron.com.'])->assertSessionHasNoErrors();
    $domain = Domain::withoutTenancy()->sole();

    expect($domain->domain)->toBe('menu.saffron.com');
    $this->actingAs($this->tenant->owner)->get(central('dashboard/saffron-table/domains'))->assertOk()
        ->assertSee('_site-verify.menu.saffron.com')->assertSee($domain->verification_token)
        ->assertSee('CNAME')->assertSee(config('dinein.dns.cname_target'))->assertSee('203.0.113.10');

    $this->actingAs($this->tenant->owner)->post(central("dashboard/saffron-table/domains/{$domain->id}/check"))->assertRedirect();
    Queue::assertPushed(CheckCustomDomain::class);
});

it('refuses hosts that cannot be custom domains', function (string $host): void {
    $this->actingAs($this->tenant->owner)->post(central('dashboard/saffron-table/domains'), ['domain' => $host])->assertSessionHasErrors('domain');
})->with(['platform.test', 'other.platform.test', 'sites.platform.test', '10.0.0.1', 'localhost', 'printer.local', 'https://menu.com', 'menu.com/path', 'nodot', 'a..com', 'menu.com:8080', '-bad.com', '*.menu.com']);

it('needs both the TXT record and the pointing record', function (): void {
    $domain = claimDomain($this->tenant);
    expect(check($domain)->isVerified())->toBeFalse();

    $this->dns->cname['menu.saffron.com'] = [config('dinein.dns.cname_target')];
    expect(check($domain)->isVerified())->toBeFalse();

    $this->dns->cname = [];
    $this->dns->txt[$domain->txtName()] = [$domain->verification_token];
    expect(check($domain))->isVerified()->toBeFalse()->dns_error->toContain('does not point');

    publish($domain);
    expect(check($domain))->isVerified()->toBeTrue()->is_primary->toBeTrue()->dns_error->toBeNull();
    Notification::assertSentTo($this->tenant->owner, CustomDomainStatusChanged::class, fn ($n): bool => $n->connected);
    $this->get('http://menu.saffron.com/order')->assertOk();
});

it('accepts A and AAAA records only when all are ours', function (): void {
    $domain = claimDomain($this->tenant, 'saffron.com');
    $this->dns->txt[$domain->txtName()] = [$domain->verification_token];

    $this->dns->addresses['saffron.com'] = ['203.0.113.10', '198.51.100.7'];
    expect(check($domain)->isVerified())->toBeFalse();

    $this->dns->addresses['saffron.com'] = ['203.0.113.10', '2001:db8::10'];
    expect(check($domain)->isVerified())->toBeTrue();
});

it('lets nobody reserve a domain they do not control', function (): void {
    $squatter = restaurant('squatter-cafe');
    claimDomain($squatter);
    $domain = claimDomain($this->tenant);
    publish($domain);

    expect(check($domain)->isVerified())->toBeTrue();
});

it('does not accept the token of another restaurant', function (): void {
    $theirs = claimDomain(restaurant('squatter-cafe'));
    publish(claimDomain($this->tenant));

    expect(check($theirs)->isVerified())->toBeFalse();
});

it('moves a domain only when the previous restaurant removed its record', function (): void {
    $old = claimDomain($this->tenant);
    publish($old);
    check($old);

    $next = claimDomain(restaurant('harbour-grill'));
    publish($next);
    expect(check($next))->isVerified()->toBeFalse()->dns_error->toContain('another restaurant');

    $this->dns->txt[$next->txtName()] = [$next->verification_token];
    expect(check($next)->isVerified())->toBeTrue()
        ->and(Domain::withoutTenancy()->find($old->id))->isVerified()->toBeFalse()->dns_status->toBe(DomainDnsStatus::Failed);
    $this->get('http://menu.saffron.com/order')->assertSee('Harbour Grill');
});

it('drops a live domain after repeated failures, not after one', function (): void {
    $domain = claimDomain($this->tenant);
    publish($domain);
    check($domain);
    $this->dns->cname = [];

    expect(check($domain)->isVerified())->toBeTrue()
        ->and(check($domain)->isVerified())->toBeTrue()
        ->and(check($domain)->isVerified())->toBeFalse();
    Notification::assertSentTo($this->tenant->owner, CustomDomainStatusChanged::class, fn ($n): bool => ! $n->connected);
    $this->get('http://menu.saffron.com/')->assertNotFound();
});

it('forgives a failure that recovers', function (): void {
    $domain = claimDomain($this->tenant);
    publish($domain);
    check($domain);
    $this->dns->cname = [];
    check($domain);
    publish($domain);

    expect(check($domain))->failure_count->toBe(0)->isVerified()->toBeTrue();
});

it('queues only the checks that are due', function (): void {
    Queue::fake();
    $fresh = claimDomain($this->tenant, 'fresh.com');
    $recent = claimDomain($this->tenant, 'recent.com');
    $recent->forceFill(['last_checked_at' => now()->subMinutes(2)])->save();
    $abandoned = claimDomain($this->tenant, 'abandoned.com');
    $abandoned->forceFill(['created_at' => now()->subDays(8)])->save();
    $this->tenant->run(fn () => Domain::factory()->verified()->create(['domain' => 'live.com', 'last_checked_at' => now()->subDays(2)]));
    $this->tenant->run(fn () => Domain::factory()->verified()->create(['domain' => 'checked.com']));

    $this->artisan('domains:recheck')->assertSuccessful();

    $names = Queue::pushed(CheckCustomDomain::class)->map(fn ($job) => Domain::withoutTenancy()->find($job->domainId)->domain)->sort()->values()->all();
    expect($names)->toBe(['fresh.com', 'live.com']);
});

it('limits how many domains a restaurant adds, and keeps it to the owner', function (): void {
    for ($i = 0; $i < 5; $i++) {
        claimDomain($this->tenant, "d{$i}.com");
    }

    $this->actingAs($this->tenant->owner)->post(central('dashboard/saffron-table/domains'), ['domain' => 'six.com'])->assertSessionHasErrors('domain');
    $this->actingAs(staffOf($this->tenant, 'manager'))->get(central('dashboard/saffron-table/domains'))->assertForbidden();
});

it('only lets a verified domain become the main address', function (): void {
    $domain = claimDomain($this->tenant);

    $this->actingAs($this->tenant->owner)->put(central("dashboard/saffron-table/domains/{$domain->id}/primary"))->assertStatus(422);
});
