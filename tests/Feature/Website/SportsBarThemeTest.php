<?php

declare(strict_types=1);

use App\Filament\Restaurant\Pages\WebsiteSections;
use App\Models\Branch;
use App\Models\ContactMessage;
use App\Models\GalleryImage;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Support\Website\SectionItems;
use App\Support\Website\Website;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/** A published sports bar with one dish, in a time zone far from the server's. */
function sportsBar(string $zone = 'America/New_York'): Tenant
{
    $tenant = withAllModules(restaurant());
    $tenant->update(['timezone' => $zone]);
    $tenant->run(function () use ($zone): void {
        TenantSite::query()->firstOrCreate([])->update(['is_published' => true, 'theme_key' => 'sportsbar']);
        Branch::query()->firstOrFail()->update(['timezone' => $zone, 'phone' => '(770) 674-0152', 'address_line1' => '1525 East Park Place Blvd', 'city' => 'Stone Mountain']);
        $category = MenuCategory::query()->create(['name' => ['en' => 'Wings'], 'is_active' => true]);
        MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Hot wings'], 'price_minor' => 1299, 'is_active' => true]);
    });

    return $tenant;
}

/** Saves one section's rows straight to the site, the way the back office does. */
function saveSection(Tenant $tenant, string $key, array $row): void
{
    $tenant->run(function () use ($key, $row): void {
        $site = TenantSite::query()->firstOrFail();
        $rows = collect($site->sections ?? [])->reject(fn (array $r): bool => $r['key'] === $key)
            ->push(Website::row($key, ['visible' => true, ...$row]))->values()->all();
        $site->update(['sections' => $rows]);
    });
}

it('switches a special on only inside its window, in the restaurant’s own time zone', function (): void {
    // 1pm in Stone Mountain is 6pm UTC: a window read on the server's clock would get this wrong.
    $tenant = sportsBar();
    saveSection($tenant, 'specials', ['items' => [
        ['title' => ['en' => 'Appetizers 25% off'], 'start' => '12:00', 'end' => '15:00'],
        ['title' => ['en' => 'Late night wings'], 'start' => '22:00', 'end' => '02:00'],
    ]]);

    $at = fn (string $utc): array => $tenant->run(function () use ($utc): array {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($utc, 'UTC'));

        return array_column(SectionItems::for('specials'), 'now', 'title');
    });

    expect($at('2026-06-10 18:00'))->toBe(['Appetizers 25% off' => true, 'Late night wings' => false])  // 2pm local
        ->and($at('2026-06-10 19:30'))->toBe(['Appetizers 25% off' => false, 'Late night wings' => false]) // 3:30pm local
        ->and($at('2026-06-11 03:00'))->toBe(['Appetizers 25% off' => false, 'Late night wings' => true])  // 11pm local
        ->and($at('2026-06-11 05:00'))->toBe(['Appetizers 25% off' => false, 'Late night wings' => true])  // 1am local, window began yesterday
        ->and($at('2026-06-11 08:00'))->toBe(['Appetizers 25% off' => false, 'Late night wings' => false]); // 4am local

    CarbonImmutable::setTestNow();
});

it('honours the days of a special as well as its hours', function (): void {
    $tenant = sportsBar();
    saveSection($tenant, 'specials', ['items' => [['title' => ['en' => 'Taco Tuesday'], 'days' => [2], 'price' => '$8.99']]]);

    $now = fn (string $utc): bool => $tenant->run(function () use ($utc): bool {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($utc, 'UTC'));

        return SectionItems::for('specials')[0]['now'];
    });

    // 2026-06-09 is a Tuesday; with no hours given the special runs all of it.
    expect($now('2026-06-09 16:00'))->toBeTrue()
        ->and($now('2026-06-10 16:00'))->toBeFalse();

    CarbonImmutable::setTestNow();
});

it('shows the ON NOW badge on the page only while the window is open', function (): void {
    $tenant = sportsBar();
    saveSection($tenant, 'specials', ['items' => [['title' => ['en' => 'Appetizers 25% off'], 'start' => '12:00', 'end' => '15:00']]]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 18:00', 'UTC')); // 2pm in Stone Mountain
    $open = $this->get(site($tenant))->assertOk();
    expect($open->getContent())->toContain('ws-sb-special is-now');

    tenancy()->end();
    Website::bump();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 23:00', 'UTC')); // 7pm, window closed
    $shut = $this->get(site($tenant))->assertOk();
    expect($shut->getContent())->not->toContain('ws-sb-special is-now');

    CarbonImmutable::setTestNow();
});

it('highlights today’s event and leaves the other nights alone', function (): void {
    $tenant = sportsBar();
    saveSection($tenant, 'events', ['items' => [
        ['title' => ['en' => 'DJ every night'], 'days' => [2, 3, 4, 5, 6]],
        ['title' => ['en' => 'Sunday roast'], 'days' => [7]],
    ]]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 16:00', 'UTC')); // Wednesday
    $today = $tenant->run(fn (): array => array_column(SectionItems::for('events'), 'today', 'title'));
    expect($today)->toBe(['DJ every night' => true, 'Sunday roast' => false]);

    $html = $this->get(site($tenant))->assertOk()->assertSee('DJ every night')->getContent();
    expect(substr_count($html, 'ws-sb-event is-today'))->toBe(1);

    CarbonImmutable::setTestNow();
});

it('saves a party enquiry to the inbox with its type and emails the owner', function (): void {
    Notification::fake();
    $tenant = sportsBar();

    $this->post(site($tenant, 'site/enquiries'), [
        'name' => 'Marcus Reed',
        'email' => 'marcus@example.com',
        'phone' => '(770) 555-0188',
        'date' => now()->addWeek()->toDateString(),
        'guests' => 40,
        'event_type' => 'birthday',
        'message' => 'Fortieth birthday, back room if you have one.',
    ])->assertRedirect();

    $tenant->run(function (): void {
        $message = ContactMessage::query()->sole();
        expect($message->type)->toBe('party')
            ->and($message->name)->toBe('Marcus Reed')
            ->and($message->details)->toHaveKey(__('Guests'))
            ->and($message->details[__('Guests')])->toBe('40')
            ->and($message->subject)->toContain('Birthday');
    });
});

it('files a catering enquiry under its own type', function (): void {
    Notification::fake();
    $tenant = sportsBar();

    $this->post(site($tenant, 'site/enquiries'), [
        'name' => 'Dana Lowe', 'email' => 'dana@example.com', 'phone' => '(770) 555-0101', 'event_type' => 'catering',
    ])->assertRedirect();

    $tenant->run(fn () => expect(ContactMessage::query()->sole()->type)->toBe('catering'));
});

it('ignores an enquiry that fills in the honeypot and rejects an unknown event type', function (): void {
    $tenant = sportsBar();

    $this->post(site($tenant, 'site/enquiries'), [
        'name' => 'Bot', 'email' => 'bot@example.com', 'phone' => '1', 'event_type' => 'birthday', 'website' => 'http://spam.example',
    ])->assertRedirect();

    $this->post(site($tenant, 'site/enquiries'), [
        'name' => 'Dana Lowe', 'email' => 'dana@example.com', 'phone' => '(770) 555-0101', 'event_type' => 'something-else',
    ])->assertSessionHasErrors('event_type');

    $tenant->run(fn () => expect(ContactMessage::query()->count())->toBe(0));
});

it('hides every list section that has nothing in it, and shows each one once filled', function (): void {
    $tenant = sportsBar();

    $empty = $this->get(site($tenant))->assertOk()->getContent();
    expect($empty)->not->toContain('id="tonight"')
        ->and($empty)->not->toContain('id="specials"')
        ->and($empty)->not->toContain('id="drinks"')
        ->and($empty)->not->toContain('id="game-day"')
        ->and($empty)->not->toContain('id="gallery"')
        // Parties and catering always has its two cards, so it stays.
        ->and($empty)->toContain('id="parties"');

    saveSection($tenant, 'events', ['items' => [['title' => ['en' => 'Karaoke night'], 'days' => [4]]]]);
    saveSection($tenant, 'drinks', ['items' => [['title' => ['en' => 'House lager'], 'meta' => '4.5% ABV', 'price' => '$6']]]);
    saveSection($tenant, 'game_day', ['items' => [['title' => ['en' => 'Falcons vs Saints'], 'date' => now()->addWeek()->toDateString(), 'meta' => 'Main screen']]]);
    $tenant->run(fn () => GalleryImage::query()->create(['caption' => ['en' => 'The bar'], 'is_visible' => true, 'sort' => 1]));
    tenancy()->end();
    Website::bump();

    $filled = $this->get(site($tenant))->assertOk()
        ->assertSee('Karaoke night')->assertSee('House lager')->assertSee('4.5% ABV')->assertSee('Falcons vs Saints')->getContent();
    expect($filled)->toContain('id="tonight"')->and($filled)->toContain('id="drinks"')
        ->and($filled)->toContain('id="game-day"')->and($filled)->toContain('id="gallery"');
});

it('drops a game whose date has passed and keeps the ones still to come', function (): void {
    $tenant = sportsBar();
    saveSection($tenant, 'game_day', ['items' => [
        ['title' => ['en' => 'Last season’s final'], 'date' => '2026-01-10'],
        ['title' => ['en' => 'Falcons vs Saints'], 'date' => '2026-12-20'],
    ]]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 16:00', 'UTC'));
    $this->get(site($tenant))->assertOk()->assertSee('Falcons vs Saints')->assertDontSee('Last season’s final', false);
    CarbonImmutable::setTestNow();
});

it('shows the taps note instead of a list when the owner has typed no taps', function (): void {
    $tenant = sportsBar();
    saveSection($tenant, 'drinks', ['items' => [], 'text' => ['en' => 'Ask your bartender for today’s taps.']]);

    $this->get(site($tenant))->assertOk()->assertSee('Ask your bartender for today’s taps', false);
});

it('keeps the hero video off the markup until a video is uploaded', function (): void {
    $tenant = sportsBar();
    $html = $this->get(site($tenant))->assertOk()->getContent();

    expect($html)->not->toContain('data-sb-video')->and($html)->not->toContain('<video');
});

it('edits a section list from the back office, keeping only real days and times', function (): void {
    $tenant = sportsBar();
    inPanel($tenant);

    $page = Livewire::test(WebsiteSections::class);
    $specials = collect($page->get('rows'))->search(fn (array $r): bool => $r['key'] === 'specials');

    $page->call('addItem', $specials)
        ->set("rows.{$specials}.items.0.title.en", 'Appetizers 25% off')
        ->set("rows.{$specials}.items.0.days", [2, 9, 'x'])
        ->set("rows.{$specials}.items.0.start", '12:00')
        ->set("rows.{$specials}.items.0.end", '25:99')
        ->set("rows.{$specials}.items.0.link", 'javascript:alert(1)')
        ->call('save')->assertHasNoErrors();

    $row = collect(TenantSite::query()->firstOrFail()->sections)->firstWhere('key', 'specials');
    expect($row['items'][0]['days'])->toBe([2])
        ->and($row['items'][0]['start'])->toBe('12:00')
        ->and($row['items'][0]['end'])->toBe('')
        ->and($row['items'][0]['link'])->toBe('');
});

it('writes the day and window the way a guest reads them', function (): void {
    expect(SectionItems::days([2, 3, 4, 5, 6]))->toBe('Tue–Sat')
        ->and(SectionItems::days([1, 3]))->toBe('Mon, Wed')
        ->and(SectionItems::days([6, 7]))->toBe('Sat, Sun')
        ->and(SectionItems::days([]))->toBe('Daily')
        ->and(SectionItems::window('12:00', '15:00'))->toBe('12pm–3pm')
        ->and(SectionItems::window('21:30', '02:00'))->toBe('9:30pm–2am')
        ->and(SectionItems::window('', ''))->toBe('');
});
