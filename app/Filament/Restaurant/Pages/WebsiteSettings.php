<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Support\Website\Website;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Website › Settings: on or off, contact details, social links, WhatsApp, top-bar promo, about text,
 * map, SEO defaults and an optional analytics ID (loaded only after the visitor allows it).
 *
 * @property-read Schema $form
 */
class WebsiteSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-settings-2';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'website/settings';

    protected string $view = 'filament.restaurant.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    private const array SOCIALS = ['facebook', 'instagram', 'youtube', 'tiktok', 'x'];

    public static function getNavigationLabel(): string
    {
        return __('Website settings');
    }

    public function getTitle(): string
    {
        return __('Website settings');
    }

    public static function canAccess(): bool
    {
        return WebsiteAppearance::canAccess();
    }

    public function mount(): void
    {
        $site = app(Website::class)->site();
        $this->form->fill([
            'is_published' => $site->is_published,
            'settings' => array_intersect_key((array) ($site->settings ?? []), array_flip(Website::SETTINGS)),
            'social' => array_intersect_key((array) ($site->social_links ?? []), array_flip(self::SOCIALS)),
            'tagline' => $site->getTranslations('tagline'),
            'about' => $site->getTranslations('about'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $text = fn (string $name, string $label, int $max = 160): TextInput => TextInput::make('settings.'.$name)->label(__($label))->maxLength($max);

        return $schema->statePath('data')->components([
            Section::make(__('Website'))->schema([
                Toggle::make('is_published')->label(__('Website is on'))->helperText(__('Off: your address shows the online menu instead.')),
            ]),
            Section::make(__('About your restaurant'))->schema([
                Translatable::fields('tagline', 'Tagline', required: false),
                Translatable::fields('about', 'About text', textarea: true, required: false),
                Grid::make(2)->schema([$text('years', 'Years of experience (badge)', 4)->numeric(), $text('video_url', 'Video link (https://www.youtube.com/embed/…)', 255)->url()]),
            ]),
            Section::make(__('Contact & top bar'))->columns(2)->schema([
                $text('email', 'Email')->email(), $text('phone', 'Phone', 32), $text('address', 'Address', 255), $text('whatsapp', 'WhatsApp number', 32),
                $text('delivery_note', 'Delivery note (top bar)'), $text('promo_text', 'Promo or coupon line (top bar)'),
            ]),
            Section::make(__('Social links'))->columns(2)->schema(array_map(fn (string $n): TextInput => TextInput::make('social.'.$n)->label(ucfirst($n))->url()->startsWith(['https://'])->maxLength(255), self::SOCIALS)),
            Section::make(__('Map, SEO and analytics'))->columns(2)->schema([
                $text('map_query', 'Map address or place name', 255), $text('maps_key', 'Google Maps API key (optional)', 120),
                $text('seo_title', 'Default page title', 70), Textarea::make('settings.seo_description')->label(__('Default description'))->maxLength(160)->rows(2),
                $text('analytics_id', 'Analytics ID (optional, e.g. G-XXXXXXX)', 24)->regex('/^[A-Za-z0-9-]{4,24}$/'),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        $site = app(Website::class)->site();
        $settings = array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : $v, array_intersect_key((array) ($state['settings'] ?? []), array_flip(Website::SETTINGS))), fn ($v) => $v !== null && $v !== '');

        $site->update([
            'is_published' => (bool) $state['is_published'],
            'settings' => $settings,
            'social_links' => array_filter((array) ($state['social'] ?? [])),
            'tagline' => Translatable::clean(['tagline' => $state['tagline'] ?? []], ['tagline'])['tagline'],
            'about' => Translatable::clean(['about' => $state['about'] ?? []], ['about'])['about'],
        ]);
        activity('website')->causedBy(auth()->user())->performedOn($site)->event('website.settings')->withProperties(['is_published' => (bool) $state['is_published']])->log('Website settings saved');
        Notification::make()->success()->title(__('Saved'))->send();
    }
}
