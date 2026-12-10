<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\RestaurantResource;
use App\Models\TenantSite;
use App\Support\Website\Theme;
use App\Support\Website\ThemeRegistry;
use App\Support\Website\Website;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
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

    /** Homepage texts kept in the website settings JSON (edited here, not in Website settings). */
    public const array TEXTS = ['about_title', 'about_text', 'about_card_1', 'about_card_2', 'about_card_3', 'sale_title', 'footer_about', 'promo_bar_text', 'menu_hero_label', 'menu_hero_line1', 'menu_hero_line2', 'menu_hero_subtitle', 'menu_layout'];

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

    /** "Activate" on a theme card: a Filament confirmation modal (no browser confirm()). */
    public function activateThemeAction(): Action
    {
        return Action::make('activateTheme')->label(__('Activate'))->requiresConfirmation()->icon('lucide-check')
            ->modalHeading(fn (array $arguments): string => __('Switch the website to :name?', ['name' => __(app(ThemeRegistry::class)->find((string) ($arguments['theme'] ?? ''))?->name ?? '')]))
            ->modalDescription(__('Your content, photos and settings are kept. You can switch back at any time.'))
            ->modalSubmitActionLabel(__('Activate'))
            ->action(fn (array $arguments) => $this->activate((string) ($arguments['theme'] ?? '')));
    }

    public function resetBrandingAction(): Action
    {
        return Action::make('resetBranding')->label(__('Reset to theme defaults'))->color('gray')->requiresConfirmation()
            ->modalHeading(__('Use the theme’s own colours and fonts again?'))->modalSubmitActionLabel(__('Reset'))
            ->action(fn () => $this->resetBranding());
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
                Select::make('hero_media')->label(__('Hero shows'))->options(['3d' => __('3D scene (image on slow phones)'), 'image' => __('Image only')])->default('3d')->selectablePlaceholder(false)
                    ->helperText(__('“3D scene” builds an animated scene and uses your hero image only as the fallback. If you have uploaded a real hero photo, choose “Image only” so guests see the photo.')),
                SpatieMediaLibraryFileUpload::make('hero')->label(__('Hero image (also the 3D fallback)'))->collection('hero')->image()->maxSize(5120),
                Toggle::make('enable_3d')->label(__('Allow 3D on this website'))->default(true),
                Toggle::make('enable_ai')->label(__('Show the “What should I eat?” helper'))->default(true),
            ]),
            Section::make(__('Homepage images and text (Spice & Heritage)'))->description(__('Empty fields use your dishes and the theme’s wording.'))->collapsible()->columns(2)->schema([
                SpatieMediaLibraryFileUpload::make('hero_images')->label(__('Hero collage dishes (top-down photos, up to 6)'))->collection('hero_images')->image()->multiple()->reorderable()->maxFiles(6)->maxSize(4096)->columnSpanFull(),
                SpatieMediaLibraryFileUpload::make('about_image')->label(__('About photo'))->collection('about_image')->image()->maxSize(5120),
                SpatieMediaLibraryFileUpload::make('flex_bg')->label(__('Set-meal band background'))->collection('flex_bg')->image()->maxSize(5120),
                TextInput::make('about_title')->label(__('About heading'))->maxLength(90),
                TextInput::make('promo_bar_text')->label(__('Top bar promo text'))->maxLength(120),
                Textarea::make('about_text')->label(__('About text'))->rows(3)->maxLength(600)->columnSpanFull(),
                SpatieMediaLibraryFileUpload::make('about_cards')->label(__('About cards (3 images, in order)'))->collection('about_cards')->image()->multiple()->reorderable()->maxFiles(3)->maxSize(4096)->columnSpanFull(),
                TextInput::make('about_card_1')->label(__('Card 1 caption'))->maxLength(60),
                TextInput::make('about_card_2')->label(__('Card 2 caption'))->maxLength(60),
                TextInput::make('about_card_3')->label(__('Card 3 caption'))->maxLength(60),
                TextInput::make('sale_title')->label(__('Sale heading (e.g. Anniversary sale)'))->maxLength(60),
                Textarea::make('footer_about')->label(__('Footer about text'))->rows(2)->maxLength(300)->columnSpanFull(),
            ]),
            // The /menu page hero, for every theme. Empty fields use neutral text with the restaurant's name.
            Section::make(__('Menu page'))->description(__('The banner at the top of your online menu. Empty fields use your restaurant’s name.'))->collapsible()->columns(2)->schema([
                TextInput::make('menu_hero_label')->label(__('Small label (e.g. Our menu)'))->maxLength(30),
                Select::make('menu_layout')->label(__('Dish cards'))->options(['' => __('Photo on the side (default)'), 'list' => __('Compact rows')])->selectablePlaceholder(false),
                TextInput::make('menu_hero_line1')->label(__('Heading, first line'))->maxLength(40),
                TextInput::make('menu_hero_line2')->label(__('Heading, second line (accent colour)'))->maxLength(40),
                Textarea::make('menu_hero_subtitle')->label(__('Text under the heading'))->rows(2)->maxLength(200)->columnSpanFull(),
                SpatieMediaLibraryFileUpload::make('menu_hero')->label(__('Menu banner image (a dish, square works best)'))->collection('menu_hero')->image()->maxSize(5120)->columnSpanFull(),
            ]),
            Section::make(__('Footer'))->collapsible()->schema([
                Toggle::make('newsletter_enabled')->label(__('Show the newsletter sign-up in the footer'))->default(true),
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
        foreach (self::TEXTS as $key) {
            $hero[$key] = trim((string) ($state[$key] ?? ''));
        }
        $hero['newsletter_enabled'] = ($state['newsletter_enabled'] ?? true) ? '1' : '0';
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
            'newsletter_enabled' => $website->flag('newsletter_enabled', true, $site),
        ] + array_combine(self::TEXTS, array_map(fn (string $k): ?string => $website->setting($k, $site), self::TEXTS)));
    }
}
