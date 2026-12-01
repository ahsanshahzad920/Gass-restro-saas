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
        return __('Appearance');
    }

    public function getTitle(): string
    {
        return __('Website appearance');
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
        $fonts = array_combine(array_keys(Website::FONTS), array_keys(Website::FONTS));

        return $schema->statePath('data')->model($this->site())->components([
            Section::make(__('Branding'))->description(__('Your logo, colours and fonts, on top of the theme defaults.'))->columns(2)->schema([
                SpatieMediaLibraryFileUpload::make('logo')->label(__('Logo'))->collection('logo')->image()->maxSize(2048),
                SpatieMediaLibraryFileUpload::make('favicon')->label(__('Favicon'))->collection('favicon')->acceptedFileTypes(['image/png', 'image/x-icon', 'image/svg+xml', 'image/vnd.microsoft.icon'])->maxSize(512),
                ColorPicker::make('primary')->label(__('Primary colour'))->regex('/^#[0-9a-fA-F]{6}$/')->required(),
                ColorPicker::make('accent')->label(__('Accent colour'))->regex('/^#[0-9a-fA-F]{6}$/')->required(),
                ColorPicker::make('background')->label(__('Background colour'))->regex('/^#[0-9a-fA-F]{6}$/')->required(),
                Select::make('heading_font')->label(__('Heading font'))->options($fonts)->required()->native(false),
                Select::make('body_font')->label(__('Body font'))->options($fonts)->required()->native(false),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        $site = $this->site();
        $branding = array_intersect_key($state, array_flip(['primary', 'accent', 'background', 'heading_font', 'body_font']));
        $site->update(['branding' => $branding]);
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
        $this->form->fill(array_intersect_key($branding, array_flip(['primary', 'accent', 'background', 'heading_font', 'body_font'])));
    }
}
