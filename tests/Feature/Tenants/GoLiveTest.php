<?php

declare(strict_types=1);

use App\Actions\Tenants\ChangeTenantStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Exceptions\Tenancy\InvalidTenantTransition;
use App\Filament\Platform\Pages\PlatformSettings as PlatformSettingsPage;
use App\Filament\Platform\Resources\TenantResource\ViewTenant;
use App\Models\Activity;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\RestaurantAwaitingReview;
use App\Notifications\RestaurantStatusChanged;
use App\Support\Settings\PlatformSettings;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    Notification::fake();
    $this->admin = User::factory()->superAdmin()->create();
});

function subscribe($tenant, array $with = []): Subscription
{
    return $tenant->run(fn () => Subscription::factory()->create($with));
}

it('goes live with a verified email and a plan', function (): void {
    $tenant = restaurant(status: TenantStatus::Pending);
    subscribe($tenant);

    expect($tenant->fresh()->status)->toBe(TenantStatus::Active)->and($tenant->fresh()->went_live_at)->not->toBeNull();
    Notification::assertSentTo($tenant->owner, RestaurantStatusChanged::class, fn ($n): bool => $n->status === TenantStatus::Active);
});

it('goes live with a running trial', function (): void {
    $tenant = restaurant(status: TenantStatus::Pending);
    subscribe($tenant, ['status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->addDays(7)]);

    expect($tenant->fresh()->status)->toBe(TenantStatus::Active);
});

it('waits for both conditions, in either order', function (): void {
    $tenant = restaurant(status: TenantStatus::Pending, owner: User::factory()->unverified()->create());
    subscribe($tenant);
    expect($tenant->fresh()->status)->toBe(TenantStatus::Pending);

    $tenant->owner->markEmailAsVerified();
    event(new Verified($tenant->owner));
    expect($tenant->fresh()->status)->toBe(TenantStatus::Active);
});

it('does not go live on a plan that is not running', function (array $with): void {
    $tenant = restaurant(status: TenantStatus::Pending);
    subscribe($tenant, $with);

    expect($tenant->fresh()->status)->toBe(TenantStatus::Pending);
})->with([
    'incomplete' => [['status' => SubscriptionStatus::Incomplete]],
    'expired' => [['status' => SubscriptionStatus::Expired]],
    'ended trial' => [['status' => SubscriptionStatus::Trialing, 'trial_ends_at' => '2020-01-01']],
    'trial without an end' => [['status' => SubscriptionStatus::Trialing]],
    'ended period' => [['status' => SubscriptionStatus::Active, 'current_period_ends_at' => '2020-01-01']],
]);

it('is off by default and switched by a super admin only', function (): void {
    expect(app(PlatformSettings::class)->requiresRestaurantApproval())->toBeFalse();

    // Platform > Settings (the old admin/settings/approval route was retired).
    $this->actingAs(restaurant()->owner)->get(central('admin/settings'))->assertRedirect();
    platformPage($this->admin);
    Livewire::test(PlatformSettingsPage::class)->set('data.require_approval', true)->call('save')->assertHasNoErrors();

    expect(app(PlatformSettings::class)->requiresRestaurantApproval())->toBeTrue();
});

it('waits for review when approval is on', function (): void {
    app(PlatformSettings::class)->setRequiresRestaurantApproval(true);
    $tenant = restaurant(status: TenantStatus::Pending);
    subscribe($tenant);

    expect($tenant->fresh()->status)->toBe(TenantStatus::PendingReview);
    Notification::assertSentTo($this->admin, RestaurantAwaitingReview::class);
    $this->get(site($tenant))->assertStatus(503)->assertSee('opening soon');
    $this->actingAs($tenant->owner)->get(central('manage/saffron-table/welcome'))->assertOk()->assertSee('looking at your restaurant');
});

/** Platform > Restaurants > one restaurant: the go-live review actions (the old status route was retired). */
function reviewPage(User $admin, Tenant $tenant)
{
    platformPage($admin);

    return Livewire::test(ViewTenant::class, ['record' => $tenant->getRouteKey()]);
}

function platformPage(User $admin): void
{
    test()->actingAs($admin);
    Filament::setCurrentPanel('platform');
}

it('approves', function (): void {
    $tenant = restaurant(status: TenantStatus::PendingReview);
    reviewPage($this->admin, $tenant)->callAction('reactivate')->assertHasNoActionErrors();

    expect($tenant->fresh()->status)->toBe(TenantStatus::Active);
    Notification::assertSentTo($tenant->owner, RestaurantStatusChanged::class);
    $this->followingRedirects()->get(site($tenant))->assertOk();
    expect(Activity::query()->where('event', 'restaurant.active')->sole())->causer_id->toBe($this->admin->id)->tenant_id->toBe($tenant->id);
});

it('rejects with a reason, and the owner can send it again', function (): void {
    $tenant = restaurant(status: TenantStatus::PendingReview);

    reviewPage($this->admin, $tenant)->callAction('reject', ['reason' => ''])->assertHasActionErrors(['reason' => 'required']);
    reviewPage($this->admin, $tenant)->callAction('reject', ['reason' => 'Please add your address'])->assertHasNoActionErrors();

    Notification::assertSentTo($tenant->owner, RestaurantStatusChanged::class, fn ($n): bool => $n->reason === 'Please add your address');
    $this->actingAs($tenant->owner)->get(central('manage/saffron-table/welcome'))->assertSee('Please add your address');
    $this->actingAs($tenant->owner)->post(central('manage/saffron-table/resubmit'))->assertRedirect();
    expect($tenant->fresh()->status)->toBe(TenantStatus::PendingReview);
});

it('keeps review actions away from everyone else', function (): void {
    $tenant = restaurant(status: TenantStatus::PendingReview);
    $this->actingAs($tenant->owner)->get(central('admin/tenants/'.$tenant->getRouteKey()))->assertRedirect();
    auth()->guard('web')->logoutCurrentDevice();
    $this->get(central('admin/tenants/'.$tenant->getRouteKey()))->assertRedirect();
    expect($tenant->fresh()->status)->toBe(TenantStatus::PendingReview);
});

it('refuses impossible status changes', function (TenantStatus $from, TenantStatus $to): void {
    $tenant = restaurant(status: $from);

    expect(fn () => app(ChangeTenantStatus::class)->handle($tenant, $to))->toThrow(InvalidTenantTransition::class);
})->with([
    [TenantStatus::Closed, TenantStatus::Active], [TenantStatus::Pending, TenantStatus::Suspended],
    [TenantStatus::Active, TenantStatus::Rejected], [TenantStatus::Active, TenantStatus::Pending],
]);

it('blocks a suspended restaurant everywhere', function (): void {
    $tenant = restaurant();
    customerOf($tenant);
    $waiter = staffOf($tenant, 'waiter');
    $customer = browser();
    $customer->post(site($tenant, 'login'), ['email' => 'diner@example.com', 'password' => 'long-password-1']);
    $token = $this->postJson(site($tenant, 'api/v1/customer/tokens'), ['email' => 'diner@example.com', 'password' => 'long-password-1', 'device_name' => 'P'])->json('token');

    app(ChangeTenantStatus::class)->handle($tenant, TenantStatus::Suspended, $this->admin, 'Unpaid invoices');

    $customer->get(site($tenant))->assertStatus(503)->assertHeader('X-Robots-Tag', 'noindex');
    $customer->get(site($tenant, 'account'))->assertStatus(503);
    $customer->post(site($tenant, 'login'), ['email' => 'diner@example.com', 'password' => 'long-password-1'])->assertStatus(503);
    $this->withToken($token)->getJson(site($tenant, 'api/v1/customer/me'))->assertStatus(503);
    $this->flushHeaders();

    $this->actingAs($waiter, 'web')->get(central('manage/saffron-table/welcome'))->assertOk()->assertSee('is paused');
    $this->flushSession();
    $this->actingAs($tenant->owner, 'web')->get(central('manage/saffron-table/staff'))->assertRedirect(central('manage/saffron-table/welcome'));
    $this->actingAs($tenant->owner, 'web')->post(central('manage/saffron-table/domains'), ['domain' => 'menu.acme.com'])->assertForbidden();

    app(ChangeTenantStatus::class)->handle($tenant, TenantStatus::Active, $this->admin);
    $customer->get(site($tenant, 'account'))->assertOk();
});
