<?php

declare(strict_types=1);

use App\Actions\Staff\ImportStaff;
use App\Actions\Staff\PosPin;
use App\Enums\MembershipStatus;
use App\Enums\TenantRole;
use App\Filament\Restaurant\Pages\ActivityLog;
use App\Filament\Restaurant\Pages\Localization;
use App\Filament\Restaurant\Pages\NotificationSettings;
use App\Filament\Restaurant\Pages\Roles;
use App\Filament\Restaurant\Pages\Settings;
use App\Filament\Restaurant\Resources\BranchResource\ManageBranches;
use App\Filament\Restaurant\Resources\StaffResource\ManageStaff;
use App\Filament\Restaurant\Resources\TaxResource\ManageTaxes;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\NotificationChannel;
use App\Models\Order;
use App\Models\OrderTax;
use App\Models\StaffInvitation;
use App\Models\Tax;
use App\Support\Media\MediaQuota;
use App\Support\Settings\TenantSettings;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('lists only this restaurant\'s branches and creates one', function (): void {
    $other = restaurant('second-place');
    $foreign = $other->run(fn () => Branch::factory()->create(['name' => 'Elsewhere', 'slug' => 'elsewhere']));
    $tenant = restaurant();
    inPanel($tenant);

    Livewire::test(ManageBranches::class)
        ->assertCanNotSeeTableRecords([$foreign])
        ->callAction('create', ['name' => 'Footscray', 'slug' => 'footscray', 'business_day_cutoff' => '03:00', 'is_active' => true])
        ->assertHasNoActionErrors();

    expect(Branch::query()->where('slug', 'footscray')->value('business_day_cutoff'))->toBe('03:00:00')
        ->and(Activity::query()->where('log_name', 'branches')->where('event', 'created')->exists())->toBeTrue();
});

it('deactivates a used branch from the screen and refuses another restaurant\'s branch', function (): void {
    $other = restaurant('second-place');
    $foreign = $other->run(fn () => Branch::factory()->create(['slug' => 'elsewhere']));
    $tenant = restaurant();
    inPanel($tenant);
    $used = Branch::factory()->create(['slug' => 'used']);
    Order::factory()->create(['branch_id' => $used->id]);

    Livewire::test(ManageBranches::class)->callTableAction('remove', $used);
    expect($used->fresh()->is_active)->toBeFalse();

    expect(fn () => Livewire::test(ManageBranches::class)->callTableAction('remove', $foreign))->toThrow(Exception::class);
    expect($other->run(fn () => $foreign->fresh()->is_active))->toBeTrue();
});

it('changes roles and branches, but never lets a manager hand out more than they have', function (): void {
    $tenant = restaurant();
    $manager = staffOf($tenant, TenantRole::Manager->value);
    $waiter = staffOf($tenant, TenantRole::Waiter->value);
    inPanel($tenant, $manager);
    $second = Branch::factory()->create(['slug' => 'second']);

    Livewire::test(ManageStaff::class)
        ->callTableAction('access', membership($tenant, $waiter), ['roles' => [TenantRole::Cashier->value], 'branches' => [$second->id]])
        ->assertHasNoTableActionErrors();
    expect($waiter->fresh()->hasRole(TenantRole::Cashier->value))->toBeTrue()
        ->and(membership($tenant, $waiter)->branches()->pluck('slug')->all())->toBe(['second']);

    Livewire::test(ManageStaff::class)->callTableAction('access', membership($tenant, $waiter), ['roles' => [TenantRole::Owner->value], 'branches' => []]);
    expect($waiter->fresh()->hasRole(TenantRole::Owner->value))->toBeFalse();
});

it('sets and unlocks PINs, suspends and signs people out', function (): void {
    $tenant = restaurant();
    $cashier = staffOf($tenant, TenantRole::Cashier->value);
    inPanel($tenant);
    $row = membership($tenant, $cashier);

    Livewire::test(ManageStaff::class)->callTableAction('pin', $row, ['pin' => '2580'])->assertHasNoTableActionErrors();
    foreach (range(1, 5) as $try) {
        app(PosPin::class)->check($row->fresh(), '0000');
    }
    Livewire::test(ManageStaff::class)->callTableAction('unlock', $row->fresh());
    expect(app(PosPin::class)->check($row->fresh(), '2580'))->toBeTrue();

    $version = $cashier->fresh()->session_version;
    Livewire::test(ManageStaff::class)->callTableAction('suspend', $row->fresh());
    expect($row->fresh()->status)->toBe(MembershipStatus::Disabled)
        ->and($cashier->fresh()->session_version)->toBe($version + 1);
});

it('checks a staff CSV without inviting anyone, then imports the valid rows', function (): void {
    Mail::fake();
    $tenant = restaurant();
    $owner = inPanel($tenant);
    Branch::factory()->create(['slug' => 'harbour']);
    $file = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($file, "email,name,role,branches\nada@example.com,Ada,cashier,harbour\nbad-email,Bob,waiter,\nsam@example.com,Sam,owner,\ncy@example.com,Cy,kitchen,nowhere\n");

    $check = app(ImportStaff::class)->handle($tenant, $owner, $file, 'staff.csv', dryRun: true);
    expect($check->total_rows)->toBe(4)->and($check->valid_rows)->toBe(1)->and(array_keys($check->problems))->toBe([3, 4, 5])
        ->and(StaffInvitation::query()->count())->toBe(0);

    $run = app(ImportStaff::class)->handle($tenant, $owner, $file, 'staff.csv', dryRun: false);
    expect($run->imported_rows)->toBe(1)
        ->and(StaffInvitation::query()->sole()->branch_ids)->toBe([Branch::query()->where('slug', 'harbour')->value('id')]);
});

it('copies a default role, edits the copy, and flags permissions added later', function (): void {
    $tenant = restaurant();
    inPanel($tenant);
    $kitchen = Role::query()->where('name', TenantRole::Kitchen->value)->whereNull('tenant_id')->firstOrFail();

    Livewire::test(Roles::class)->callTableAction('copy', $kitchen, ['name' => 'Head chef'])->assertHasNoTableActionErrors();
    $copy = Role::query()->where('name', 'Head chef')->where('tenant_id', $tenant->id)->firstOrFail();
    expect($copy->permissions->pluck('name')->sort()->values()->all())->toBe($kitchen->permissions->pluck('name')->sort()->values()->all());

    $this->travel(1)->minutes();
    Permission::query()->create(['name' => 'brand.new', 'guard_name' => 'web']);
    expect(Roles::newSince($copy->fresh()))->toBe(['brand.new'])
        ->and(Roles::newSince($kitchen))->toBe([]);

    expect(fn () => Livewire::test(Roles::class)->callTableAction('copy', $kitchen, ['name' => 'kitchen']))->not->toThrow(Exception::class);
    expect(Role::query()->where('tenant_id', $tenant->id)->where('name', 'kitchen')->exists())->toBeFalse();
});

it('saves restaurant settings and shows where each value comes from', function (): void {
    $tenant = restaurant();
    inPanel($tenant);

    Livewire::test(Settings::class)->set('data.taxes__inclusive', true)->call('save')->assertHasNoErrors();

    expect(app(TenantSettings::class)->get('taxes.inclusive'))->toBeTrue()
        ->and(app(TenantSettings::class)->source('taxes.inclusive'))->toBe('restaurant');
});

it('locks the currency after the first order', function (): void {
    $tenant = restaurant();
    inPanel($tenant);

    Livewire::test(Localization::class)->set('data.currency', 'AUD')->call('save')->assertHasNoErrors();
    expect($tenant->fresh()->currency_code)->toBe('AUD');

    Order::factory()->create(['branch_id' => Branch::query()->value('id')]);
    Livewire::test(Localization::class)->assertSet('data.currency', 'AUD')->assertFormFieldIsDisabled('currency');
    $tenant->refresh();
    expect(fn () => Livewire::test(Localization::class)->set('data.currency', 'USD')->call('save'))->not->toThrow(Exception::class);
    expect($tenant->fresh()->currency_code)->toBe('AUD');
});

it('never changes past orders when a tax rate changes', function (): void {
    $tenant = restaurant();
    inPanel($tenant);
    $gst = Tax::query()->create(['name' => 'GST', 'rate' => '10.0000', 'is_inclusive' => true, 'is_active' => true]);
    $order = Order::factory()->create(['branch_id' => Branch::query()->value('id')]);
    OrderTax::query()->create(['order_id' => $order->id, 'name' => 'GST', 'rate' => '10.0000', 'is_inclusive' => true, 'taxable_minor' => 2000, 'amount_minor' => 200]);

    Livewire::test(ManageTaxes::class)->callTableAction('edit', $gst, ['name' => 'GST', 'rate' => '12.5'])->assertHasNoTableActionErrors();

    expect($gst->fresh()->rate)->toBe('12.5000')->and(OrderTax::query()->sole()->rate)->toBe('10.0000');
});

it('stops uploads when storage is full', function (): void {
    config(['dinein.media_default_mb' => 1]);
    $tenant = restaurant();

    expect(fn () => app(MediaQuota::class)->ensureRoomFor($tenant->id, 2 * 1024 * 1024))->toThrow(ValidationException::class, 'storage is full');
    app(MediaQuota::class)->ensureRoomFor($tenant->id, 1024);
});

it('shows only this restaurant\'s activity, with before and after', function (): void {
    $other = restaurant('second-place');
    $other->run(fn () => Tax::query()->create(['name' => 'Secret tax', 'rate' => '5', 'is_inclusive' => false, 'is_active' => true]));
    $tenant = restaurant();
    inPanel($tenant);
    $tax = Tax::query()->create(['name' => 'GST', 'rate' => '10', 'is_inclusive' => true, 'is_active' => true]);
    $tax->update(['rate' => '12']);

    $mine = Activity::query()->where('tenant_id', $tenant->id)->where('log_name', 'taxes')->latest('id')->firstOrFail();
    $theirs = Activity::query()->where('tenant_id', $other->id)->firstOrFail();

    Livewire::test(ActivityLog::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs]);
    expect(collect(ActivityLog::diff($mine))->firstWhere('field', 'rate'))->toBe(['field' => 'rate', 'before' => '10.0000', 'after' => '12.0000']);
});

it('keeps a saved mail password when the field is left empty, and sends a test', function (): void {
    Mail::fake();
    $tenant = restaurant();
    inPanel($tenant);

    Livewire::test(NotificationSettings::class)
        ->set('channels.mail.driver', 'smtp')->set('channels.mail.config.host', 'mail.example.com')->set('channels.mail.config.port', '587')
        ->set('channels.mail.config.password', 'first-secret')->set('channels.mail.config.from_address', 'hello@example.com')
        ->call('save', 'mail')->assertHasNoErrors();
    Livewire::test(NotificationSettings::class)->set('channels.mail.config.host', 'smtp.example.com')->call('save', 'mail');

    $channel = NotificationChannel::query()->where('channel', 'mail')->sole();
    expect($channel->config['password'])->toBe('first-secret')->and($channel->config['host'])->toBe('smtp.example.com')
        ->and($channel->getRawOriginal('config'))->not->toContain('first-secret');

    $channel->update(['driver' => 'platform']);
    Livewire::test(NotificationSettings::class)->call('test', 'mail');
    expect($channel->fresh()->tested_at)->not->toBeNull();
});

it('warns on the page and in the owner bell when Firebase push has no service-account file', function (): void {
    $tenant = restaurant();
    inPanel($tenant);

    Livewire::test(NotificationSettings::class)->assertDontSee('Push is off')
        ->set('channels.push.enabled', true)->set('channels.push.driver', 'fcm')->call('save', 'push')
        ->assertSee('Push is off – upload a service account file');

    expect($tenant->owner->fresh()->notifications()->get()->pluck('data.title'))->toContain('Push is off – upload a service account file');
});

it('keeps time-only fields as typed in a non-UTC restaurant and defaults a new branch to the restaurant country', function (): void {
    $tenant = restaurant();
    $tenant->forceFill(['country_code' => 'US', 'timezone' => 'America/New_York'])->save();
    $tenant->run(fn () => Branch::query()->update(['timezone' => 'America/New_York']));
    inPanel($tenant);
    \Filament\Support\Facades\FilamentTimezone::set('America/New_York'); // what the back-office middleware does for this restaurant

    Livewire::test(ManageBranches::class)
        ->mountAction('create')->assertActionDataSet(['country_code' => 'US'])
        ->setActionData(['name' => 'Brooklyn', 'slug' => 'brooklyn', 'business_day_cutoff' => '04:00', 'is_active' => true])
        ->callMountedAction()->assertHasNoActionErrors();

    $branch = Branch::query()->where('slug', 'brooklyn')->firstOrFail();
    expect($branch->business_day_cutoff)->toBe('04:00:00')->and($branch->country_code)->toBe('US');

    Livewire::test(ManageBranches::class)->mountTableAction('edit', $branch)->assertTableActionDataSet(fn (array $data): bool => str_starts_with((string) $data['business_day_cutoff'], '04:00'));
});

it('defaults a new tax to tax-exclusive prices in the US and Canada, inclusive elsewhere', function (): void {
    $tenant = restaurant();
    inPanel($tenant);
    Livewire::test(ManageTaxes::class)->mountAction('create')->assertActionDataSet(['is_inclusive' => true]);

    $tenant->forceFill(['country_code' => 'US'])->save();
    Livewire::test(ManageTaxes::class)->mountAction('create')->assertActionDataSet(['is_inclusive' => false]);
});
