<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\RestaurantResource;
use App\Models\TenantSite;
use App\Support\Website\Theme;
use App\Support\Website\ThemeRegistry;
use App\Support\Website\Website;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Website › Appearance: pick one of the themes (preview it first), then brand it with a logo,
 * favicon, colours and fonts on top of the theme defaults. Content is untouched by a theme change.
 *
 * @property-read Schema $form
 */
class WebsiteAppearance extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-palette';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'website/appearance';

    protected string $view = 'filament.restaurant.website-appearance';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Website theme');
    }

    public function getTitle(): string
    {
        return __('Website theme');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('website') && (auth()->user()?->can('website.design') ?? false);
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    public function site(): TenantSite
    {
        return app(Website::class)->site();
    }

    /** @return array<string, Theme> */
    public function themes(): array
    {
        return app(ThemeRegistry::class)->all();
    }

    public function activeKey(): string
    {
        return app(ThemeRegistry::class)->get($this->site()->theme_key)->key;
    }

    public function previewLink(string $key): string
    {
        return app(Website::class)->previewLink(tenant(), app(ThemeRegistry::class)->get($key));
    }

    public function activate(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        $theme = app(ThemeRegistry::class)->find($key);
        abort_if($theme === null, 404);

        $site = $this->site();
        $from = $site->theme_key;
        $site->update(['theme_key' => $theme->key]);
        activity('website')->causedBy(auth()->user())->performedOn($site)->event('website.theme')->withProperties(['from' => $from, 'to' => $theme->key])->log('Website theme changed');
        $this->fillForm();
        Notification::make()->success()->title(__(':name is now your website theme', ['name' => $theme->name]))->body(__('Your content stays the same; sections this theme does not use are kept but hidden.'))->send();
    }

    public function form(Schema $schema): Schema
    {
        $pairs = array_map(fn (array $p): string => $p[0].' + '.$p[1], Website::FONT_PAIRS);

        return $schema->statePath('data')->model($this->site())->components([
            Section::make(__('Branding'))->description(__('Your logo, colours and fonts, on top of the theme defaults.'))->columns(2)->schema([
                SpatieMediaLibraryFileUpload::make('logo')->label(__('Logo'))->collection('logo')->image()->maxSize(2048),
                SpatieMediaLibraryFileUpload::make('favicon')->label(__('Favicon'))->collection('favicon')->acceptedFileTypes(['image/png', 'image/x-icon', 'image/svg+xml', 'image/vnd.microsoft.icon'])->maxSize(512),
                ...array_map(fn (string $name, string $label): ColorPicker => ColorPicker::make($name)->label(__($label))->regex('/^#[0-9a-fA-F]{6}$/')->required(), Website::COLOURS,
                    ['Primary colour', 'Accent colour', 'Page background', 'Section background', 'Body text', 'Headings', 'Borders']),
                Select::make('font_pair')->label(__('Fonts (headings + text)'))->options($pairs)->required()->native(false),
            ]),
            Section::make(__('Hero'))->description(__('The first thing visitors see.'))->columns(2)->schema([
                TextInput::make('hero_headline')->label(__('Headline'))->maxLength(90)->placeholder(__('Leave empty for the theme’s headline')),
                TextInput::make('hero_subtext')->label(__('Text under the headline'))->maxLength(200),
                Select::make('hero_media')->label(__('Hero shows'))->options(['3d' => __('3D scene (image on slow phones)'), 'image' => __('Image only')])->default('3d')->selectablePlaceholder(false),
                SpatieMediaLibraryFileUpload::make('hero')->label(__('Hero image (also the 3D fallback)'))->collection('hero')->image()->maxSize(5120),
                Toggle::make('enable_3d')->label(__('Allow 3D on this website'))->default(true),
                Toggle::make('enable_ai')->label(__('Show the “What should I eat?” helper'))->default(true),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        $site = $this->site();
        [$heading, $body] = Website::FONT_PAIRS[$state['font_pair']] ?? Website::FONT_PAIRS['fraunces-inter'];
        $branding = array_intersect_key($state, array_flip(Website::COLOURS)) + ['heading_font' => $heading, 'body_font' => $body];
        $hero = ['hero_headline' => trim((string) ($state['hero_headline'] ?? '')), 'hero_subtext' => trim((string) ($state['hero_subtext'] ?? '')), 'hero_media' => $state['hero_media'] === 'image' ? 'image' : '3d', 'enable_3d' => $state['enable_3d'] ? '1' : '0', 'enable_ai' => $state['enable_ai'] ? '1' : '0'];
        $site->update(['branding' => $branding, 'settings' => array_filter([...(array) ($site->settings ?? []), ...$hero], fn ($v) => $v !== '')]);
        $this->form->model($site)->saveRelationships();
        activity('website')->causedBy(auth()->user())->performedOn($site)->event('website.branding')->withProperties($branding)->log('Website branding changed');
        Notification::make()->success()->title(__('Saved'))->send();
    }

    public function resetBranding(): void
    {
        abort_unless(static::canAccess(), 403);
        $site = $this->site();
        $site->update(['branding' => null]);
        activity('website')->causedBy(auth()->user())->performedOn($site)->event('website.branding')->log('Website branding reset to theme defaults');
        $this->fillForm();
        Notification::make()->success()->title(__('Reset to theme defaults'))->send();
    }

    private function fillForm(): void
    {
        $site = $this->site();
        $branding = app(Website::class)->branding(app(ThemeRegistry::class)->get($site->theme_key), $site);
        $pair = array_search([$branding['heading_font'], $branding['body_font']], Website::FONT_PAIRS, true);
        $website = app(Website::class);
        $this->form->fill(array_intersect_key($branding, array_flip(Website::COLOURS)) + [
            'font_pair' => $pair === false ? 'fraunces-inter' : $pair,
            'hero_headline' => $website->setting('hero_headline', $site), 'hero_subtext' => $website->setting('hero_subtext', $site),
            'hero_media' => $website->setting('hero_media', $site) ?? '3d', 'enable_3d' => $website->flag('enable_3d', true, $site), 'enable_ai' => $website->flag('enable_ai', true, $site),
        ]);
    }
}
