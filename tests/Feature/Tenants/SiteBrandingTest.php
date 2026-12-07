<?php

declare(strict_types=1);

use App\Actions\Media\SetFocalPoint;
use App\Actions\Site\SaveSiteBranding;
use App\Enums\UrduFont;
use App\Exceptions\Tenancy\CrossTenantWrite;
use App\Models\MenuCategory;
use App\Models\TenantSite;
use App\Support\Design\DesignTokens;
use App\Support\Design\SiteTheme;
use App\Support\Design\TemplatePreset;
use App\Support\Media\FocalPoint;
use App\Support\Money\MoneyFormat;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

it('saves colours and reports an unreadable one', function (): void {
    $theme = app(SaveSiteBranding::class)->handle($tenant = restaurant(), ['primary' => '#FFE600', 'accent' => '#c8102e']);

    expect($theme->adjustments)->toHaveKey('primary')->not->toHaveKey('accent')
        ->and($theme->tokens['--color-accent'])->toBe('#c8102e')
        ->and($tenant->run(fn () => TenantSite::query()->sole()->theme['primary']))->toBe('#FFE600');
});

it('blocks anything that is not a colour', function (string $value): void {
    $tenant = restaurant();

    expect(fn () => app(SaveSiteBranding::class)->handle($tenant, ['primary' => $value]))->toThrow(ValidationException::class);
})->with(['red', '#fff', '</style><script>', '#12345g', 'expression(1)']);

it('never prints an unsafe stored value', function (): void {
    $tenant = restaurant();
    $tenant->run(fn () => TenantSite::query()->sole()->update(['theme' => ['primary' => '#fff}</style><script>alert(1)</script>', 'urdu_font' => '";}']]));

    expect($tenant->run(fn () => SiteTheme::for($tenant)->css()))->not->toContain('<')->not->toContain('script')->toContain('--color-primary:#1a5a3e');
});

it('keeps branding apart between restaurants and away from the dashboard', function (): void {
    $a = restaurant('saffron-table');
    $b = restaurant('harbour-grill');
    app(SaveSiteBranding::class)->handle($a, ['primary' => '#c8102e']);

    expect($b->run(fn () => SiteTheme::for($b)->tokens['--color-primary']))->toBe('#1a5a3e');
    $this->followingRedirects()->get(site($a))->assertOk()->assertSee('--color-primary:#c8102e', false);
    $this->followingRedirects()->get(site($b))->assertOk()->assertDontSee('#c8102e', false);
    $this->actingAs($a->owner)->get(central('manage/saffron-table/welcome'))->assertOk()->assertDontSee('#c8102e', false);
});

it('resets to the preset and keeps other choices', function (): void {
    $tenant = restaurant();
    app(SaveSiteBranding::class)->handle($tenant, ['primary' => '#c8102e', 'urdu_font' => 'vazirmatn']);
    $theme = app(SaveSiteBranding::class)->handle($tenant, ['primary' => null]);

    expect($theme->tokens['--color-primary'])->toBe('#1a5a3e')->and($theme->urdu)->toBe(UrduFont::Vazirmatn);
});

it('uses Nastaliq for Urdu unless the restaurant chooses otherwise', function (): void {
    expect(SiteTheme::resolve(TemplatePreset::named('default'))->tokens['--font-urdu'])->toContain('Nastaliq')
        ->and(SiteTheme::resolve(TemplatePreset::named('default'), ['urdu_font' => 'vazirmatn'])->tokens['--font-urdu'])->toContain('Vazirmatn');
});

it('covers the same colour names as the dashboard wherever sites use them', function (): void {
    $names = array_map(fn (string $name): string => substr($name, 8), array_filter(array_keys(SiteTheme::resolve(TemplatePreset::named('default'))->tokens), fn (string $n): bool => str_starts_with($n, '--color-')));

    expect(array_diff($names, array_keys(DesignTokens::load()->light)))->toBe([]);
});

it('formats money for the restaurant', function (): void {
    $tenant = restaurant();
    $tenant->forceFill(['currency_code' => 'PKR', 'country_code' => 'PK'])->save();

    expect(str_replace("\u{00a0}", ' ', MoneyFormat::for($tenant)->format(1250000)))->toBe('Rs 12,500');
});

it('stores a focal point on a photo of the active restaurant only', function (): void {
    Storage::fake('public');
    $a = restaurant('saffron-table');
    $b = restaurant('harbour-grill');
    $media = $a->run(fn () => MenuCategory::factory()->create()->addMedia(UploadedFile::fake()->image('dish.jpg'))->toMediaCollection());

    expect(FocalPoint::of($media)->css())->toBe('50% 50%');
    $a->run(fn () => app(SetFocalPoint::class)->handle($media, new FocalPoint(34, 72)));
    expect(FocalPoint::of($media->fresh())->css())->toBe('34% 72%')
        ->and(fn () => $b->run(fn () => app(SetFocalPoint::class)->handle($media, new FocalPoint)))->toThrow(CrossTenantWrite::class)
        ->and(fn () => new FocalPoint(101, 0))->toThrow(InvalidArgumentException::class);
});
