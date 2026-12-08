<?php

declare(strict_types=1);

use App\Filament\Restaurant\Pages\WebsiteAppearance;
use App\Filament\Restaurant\Pages\WebsiteSections;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Tenant;
use App\Models\TenantSite;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

function dessertSite(): Tenant
{
    $tenant = withAllModules(restaurant());
    $tenant->run(function (): void {
        TenantSite::query()->firstOrCreate([])->update(['is_published' => true, 'theme_key' => 'dessert']);
        $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
        MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Suya skewer'], 'price_minor' => 1500, 'is_active' => true]);
    });

    return $tenant;
}

it('saves section texts, buttons, feature cards and item picks, and the Dessert home shows them', function (): void {
    $tenant = dessertSite();
    inPanel($tenant);
    $item = MenuItem::query()->firstOrFail();

    $page = Livewire::test(WebsiteSections::class);
    $hero = collect($page->get('rows'))->search(fn ($r) => $r['key'] === 'hero');
    $about = collect($page->get('rows'))->search(fn ($r) => $r['key'] === 'about');
    $page->set("rows.{$hero}.heading.en", 'Sweet nights in town')->set("rows.{$hero}.text.en", 'Gelato and cakes')
        ->set("rows.{$hero}.button.en", 'See desserts')->set("rows.{$hero}.link", 'javascript:alert(1)')
        ->call('addFeature', $about)->set("rows.{$about}.features.0.title.en", 'Open late')->set("rows.{$about}.features.0.icon", 'clock')
        ->call('save')->assertHasNoErrors()
        ->set('spotlight', [$item->id, null, null])->set('specialAuto', false)->set('special', [$item->id])->call('savePicks');

    $site = TenantSite::query()->firstOrFail();
    $row = collect($site->sections)->firstWhere('key', 'hero');
    expect($row['link'])->toBe('')->and($site->settings['spotlight_items'])->toBe((string) $item->id)->and($site->settings['special_items'])->toBe((string) $item->id);

    tenancy()->end();
    $this->get(site($tenant))->assertOk()->assertSee('Sweet nights in town')->assertSee('See desserts')->assertSee('Open late')
        ->assertSee('spotlight-title', false)->assertSee('Suya skewer');
});

it('uploads section images as WebP with responsive sizes and keeps at most the allowed number', function (): void {
    $tenant = dessertSite();
    inPanel($tenant);

    Livewire::test(WebsiteSections::class)
        ->set('uploads.hero_floats', [UploadedFile::fake()->image('a.png', 600, 600), UploadedFile::fake()->image('b.png', 600, 600)])
        ->call('upload', 'hero', 'hero_floats')->assertHasNoErrors()
        ->set('uploads.hero', [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
        ->call('upload', 'hero', 'hero')->assertHasErrors();

    $media = TenantSite::query()->firstOrFail()->getMedia('hero_floats');
    expect($media)->toHaveCount(2)->and($media->first()->hasGeneratedConversion('card'))->toBeTrue()
        ->and($media->first()->getUrl('card'))->toEndWith('.webp');
});

it('switches the theme through a Filament confirmation modal, not a browser confirm()', function (): void {
    $tenant = dessertSite();
    inPanel($tenant);

    Livewire::test(WebsiteAppearance::class)
        ->assertDontSeeHtml('wire:confirm')
        ->callAction('activateTheme', arguments: ['theme' => 'heritage'])->assertHasNoActionErrors();

    expect(TenantSite::query()->value('theme_key'))->toBe('heritage');
});
