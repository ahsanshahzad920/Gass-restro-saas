<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Support\Settings\PlatformSettings as Settings;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

/** Seller details on invoices, trial and grace lengths, approval of new restaurants and landing SEO. *
 * @property-read Schema $form
 */
class PlatformSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-settings';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'settings';

    protected string $view = 'filament.restaurant.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    /** Form path => settings key. */
    private const array KEYS = [
        'legal_name' => 'platform.legal_name', 'address' => 'platform.address', 'tax_id' => 'platform.tax_id', 'support_email' => 'platform.support_email',
        'trial_days' => 'billing.trial_days', 'grace_days' => 'billing.grace_days',
        'seo_title' => 'landing.seo_title', 'seo_description' => 'landing.seo_description',
        'social_instagram' => 'landing.social_instagram', 'social_facebook' => 'landing.social_facebook', 'social_linkedin' => 'landing.social_linkedin',
    ];

    public static function canAccess(): bool
    {
        return auth()->user()?->canPlatform('settings') ?? false;
    }

    public static function getNavigationLabel(): string
    {
        return __('Platform settings');
    }

    public function getTitle(): string
    {
        return __('Platform settings');
    }

    public function mount(): void
    {
        $s = app(Settings::class);
        $state = array_map(fn (string $key): ?string => $s->get($key), self::KEYS);
        $state['require_approval'] = $s->requiresRestaurantApproval();
        $state['trial_days'] ??= '14';
        $state['grace_days'] ??= '7';
        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make(__('Seller on invoices'))->columns(2)->schema([
                TextInput::make('legal_name')->label(__('Legal name'))->maxLength(160)->placeholder(config('app.name')),
                TextInput::make('tax_id')->label(__('Tax number (ABN, EIN, VAT)'))->maxLength(40),
                Textarea::make('address')->label(__('Address'))->rows(3)->maxLength(400),
                TextInput::make('support_email')->label(__('Support email'))->email()->maxLength(190),
            ]),
            Section::make(__('Subscriptions'))->columns(3)->schema([
                TextInput::make('trial_days')->label(__('Default trial (days)'))->numeric()->minValue(1)->maxValue(90)->required(),
                TextInput::make('grace_days')->label(__('Grace after a failed payment (days)'))->numeric()->minValue(1)->maxValue(30)->required(),
                Toggle::make('require_approval')->label(__('Review new restaurants before they go live'))->inline(false),
            ]),
            Section::make(__('Landing page'))->columns(2)->schema([
                TextInput::make('seo_title')->label(__('Search title'))->maxLength(70),
                TextInput::make('seo_description')->label(__('Search description'))->maxLength(160),
                TextInput::make('social_instagram')->label('Instagram')->url()->maxLength(255),
                TextInput::make('social_facebook')->label('Facebook')->url()->maxLength(255),
                TextInput::make('social_linkedin')->label('LinkedIn')->url()->maxLength(255),
            ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $s = app(Settings::class);
        foreach (self::KEYS as $field => $key) {
            $value = trim((string) ($state[$field] ?? ''));
            $s->set($key, $value === '' ? null : $value);
        }
        $s->setRequiresRestaurantApproval((bool) $state['require_approval']);
        activity('platform')->causedBy(auth()->user())->event('settings.updated')->withProperties(array_intersect_key($state, self::KEYS))->log('Updated platform settings');

        Notification::make()->title(__('Saved.'))->success()->send();
    }
}
