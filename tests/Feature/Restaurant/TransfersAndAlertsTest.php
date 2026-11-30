<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Filament\Restaurant\Resources\TaxResource\ManageTaxes;
use App\Jobs\ExportRestaurantData;
use App\Jobs\RunDataExport;
use App\Models\AuthLog;
use App\Models\DataExport;
use App\Models\Membership;
use App\Models\NotificationPreference;
use App\Models\Tax;
use App\Notifications\ExportReady;
use App\Notifications\SuspiciousSignIns;
use App\Support\Notifications\NotificationHub;
use App\Support\Settings\TenantSettings;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('queues an export from the screen and writes only this restaurant\'s rows', function (): void {
    $other = restaurant('second-place');
    $other->run(fn () => Tax::query()->create(['name' => 'Their secret tax', 'rate' => '7', 'is_inclusive' => false, 'is_active' => true]));
    $tenant = restaurant();
    inPanel($tenant);
    Tax::query()->create(['name' => '=HYPERLINK("x")', 'rate' => '10', 'is_inclusive' => true, 'is_active' => true]);

    Bus::fake();
    Livewire::test(ManageTaxes::class)->callAction('export', ['format' => 'csv']);
    Bus::assertDispatched(RunDataExport::class);

    $export = DataExport::query()->sole();
    (new RunDataExport($export->id))->handle();
    $csv = Storage::disk('local')->get($export->fresh()->path);

    expect($export->fresh()->status)->toBe('done')
        ->and($csv)->toContain("'=HYPERLINK")
        ->and($csv)->not->toContain('Their secret tax');
});

it('downloads only for the person who asked, while signed in, before expiry', function (): void {
    $tenant = restaurant();
    $manager = staffOf($tenant, TenantRole::Manager->value);
    inPanel($tenant);
    $export = DataExport::query()->create(['user_id' => $tenant->owner->id, 'dataset' => 'taxes', 'format' => 'csv', 'status' => 'queued']);
    (new RunDataExport($export->id))->handle();
    $export->refresh();
    $url = $export->downloadUrl();
    tenancy()->end();

    $this->actingAs($tenant->owner)->get($url)->assertOk();
    $this->actingAs($manager)->get($url)->assertNotFound();
    $this->actingAs($tenant->owner)->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();

    $tenant->run(fn () => Membership::query()->where('user_id', $tenant->owner->id)->update(['status' => 'disabled']));
    $this->actingAs($tenant->owner)->get($url)->assertNotFound();
});

it('exports the whole restaurant without other restaurants or secrets', function (): void {
    Mail::fake();
    $other = restaurant('second-place');
    $other->run(fn () => Tax::query()->create(['name' => 'Their secret tax', 'rate' => '7', 'is_inclusive' => false, 'is_active' => true]));
    $tenant = restaurant();
    inPanel($tenant);
    Tax::query()->create(['name' => 'Our GST', 'rate' => '10', 'is_inclusive' => true, 'is_active' => true]);
    $export = DataExport::query()->create(['user_id' => $tenant->owner->id, 'dataset' => DataExport::EVERYTHING, 'format' => 'zip', 'status' => 'queued']);

    app()->call([new ExportRestaurantData($export->id), 'handle']);

    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($export->fresh()->path));
    $all = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $all .= $zip->getFromIndex($i);
    }

    expect($all)->toContain('Our GST')->not->toContain('Their secret tax')
        ->and(str_getcsv(strtok((string) $zip->getFromName('memberships.csv'), PHP_EOL)))->not->toContain('pos_pin')->toContain('pos_pin_attempts');
});

it('logs failed sign-ins and emails the owner once the threshold is reached', function (): void {
    Notification::fake();
    $tenant = restaurant();
    $cashier = staffOf($tenant, TenantRole::Cashier->value);
    $tenant->run(fn () => app(TenantSettings::class)->set('security.failed_login_alert', 3));

    foreach (range(1, 4) as $try) {
        event(new Failed('web', null, ['email' => strtoupper($cashier->email), 'password' => 'nope']));
    }

    expect(AuthLog::query()->where('user_id', $cashier->id)->where('event', 'failed')->count())->toBe(4);
    Notification::assertSentToTimes($tenant->owner, SuspiciousSignIns::class, 1);
});

it('keeps the bell to one restaurant and follows personal preferences', function (): void {
    Mail::fake();
    $a = restaurant('first-place');
    $b = restaurant('second-place');
    $user = staffOf($a, TenantRole::Manager->value);
    staffOf($b, TenantRole::Manager->value, $user);

    $a->run(fn () => app(NotificationHub::class)->send([$user], 'staff.joined', 'Ada joined', 'Ada accepted the invitation.'));

    expect($a->run(fn () => $user->notifications()->count()))->toBe(1)
        ->and($b->run(fn () => $user->notifications()->count()))->toBe(0);

    $a->run(fn () => NotificationPreference::query()->create(['user_id' => $user->id, 'event' => 'staff.joined', 'channels' => []]));
    $a->run(fn () => app(NotificationHub::class)->send([$user], 'staff.joined', 'Bo joined', 'Bo accepted.'));
    expect($a->run(fn () => $user->notifications()->count()))->toBe(1);
});

it('tells the person in the bell when an export is ready', function (): void {
    $tenant = restaurant();
    inPanel($tenant);
    $export = DataExport::query()->create(['user_id' => $tenant->owner->id, 'dataset' => 'branches', 'format' => 'xlsx', 'status' => 'queued']);

    (new RunDataExport($export->id))->handle();

    expect($tenant->owner->notifications()->where('type', ExportReady::class)->count())->toBe(1)
        ->and($tenant->owner->notifications()->value('tenant_id'))->toBe($tenant->id);
});
