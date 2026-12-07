<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Filament\Support\Autofill;
use App\Http\Controllers\LandingController;
use App\Http\Middleware\PlatformSecurity;
use App\Models\Page as CmsPage;
use App\Support\Settings\PlatformSettings as Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Platform settings in tabs: general, branding, domains, billing & tax, trials & lifecycle, security,
 * integrations, maintenance and legal. Every value is a row in "settings" (group.key); changes are
 * audit-logged with before → after (secrets masked) by PlatformSettings::set().
 *
 * @property-read Schema $form
 */
class PlatformSettings extends Page
{
    use HasPlatformPermission;

    protected static ?string $permission = 'settings.access';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-settings';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'settings';

    protected string $view = 'filament.restaurant.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    /** Form field => [settings key, type, default]. Types: text, bool, int, json (array). */
    public const array FIELDS = [
        'legal_name' => ['platform.legal_name', 'text', null], 'address' => ['platform.address', 'text', null], 'tax_id' => ['platform.tax_id', 'text', null], 'support_email' => ['platform.support_email', 'text', null],
        'require_approval' => ['restaurants.require_approval', 'bool', '0'],
        'seo_title' => ['landing.seo_title', 'text', null], 'seo_description' => ['landing.seo_description', 'text', null],
        'social_instagram' => ['landing.social_instagram', 'text', null], 'social_facebook' => ['landing.social_facebook', 'text', null], 'social_linkedin' => ['landing.social_linkedin', 'text', null],
        'brand_name' => ['branding.name', 'text', null], 'logo_light' => ['branding.logo_light', 'text', null], 'logo_dark' => ['branding.logo_dark', 'text', null],
        'favicon' => ['branding.favicon', 'text', null], 'primary_color' => ['branding.primary_color', 'text', null], 'email_logo' => ['branding.email_logo', 'text', null],
        'reserved' => ['domains.reserved', 'text', null], 'allow_custom' => ['domains.allow_custom', 'bool', '1'], 'cname_target' => ['domains.cname_target', 'text', null],
        'default_currency' => ['billing.default_currency', 'text', 'USD'], 'currencies' => ['billing.currencies', 'json', '["USD","AUD"]'],
        'invoice_prefix' => ['billing.invoice_prefix', 'text', 'INV'], 'next_number' => ['billing.next_number', 'int', null],
        'gst_au' => ['billing.gst_au', 'bool', '0'], 'gst_rate' => ['billing.gst_rate', 'int', '10'], 'tax_labels' => ['billing.tax_labels', 'text', "AU=ABN\nNZ=GST number\nGB=VAT number\nUS=EIN"],
        'payment_terms' => ['billing.payment_terms', 'text', null], 'webhook_days' => ['billing.webhook_retention_days', 'int', '90'],
        'trial_days' => ['billing.trial_days', 'int', '14'], 'card_required' => ['billing.card_required', 'bool', '0'], 'grace_days' => ['billing.grace_days', 'int', '7'],
        'after_grace' => ['billing.after_grace', 'text', 'read_only'], 'delete_trials_days' => ['billing.delete_inactive_trial_days', 'int', null],
        'require_2fa' => ['security.require_2fa', 'bool', '1'], 'session_minutes' => ['security.session_minutes', 'int', '120'], 'max_failed' => ['security.max_failed_logins', 'int', '5'],
        'lock_minutes' => ['security.lock_minutes', 'int', '15'], 'password_min' => ['security.password_min', 'int', '12'], 'password_mixed' => ['security.password_mixed', 'bool', '1'],
        'invite_hours' => ['security.invite_hours', 'int', '72'], 'ip_allowlist' => ['security.ip_allowlist', 'text', null], 'audit_days' => ['security.audit_retention_days', 'int', '365'],
        'ga_id' => ['integrations.ga_id', 'text', null], 'meta_pixel' => ['integrations.meta_pixel', 'text', null],
        'turnstile_site_key' => ['integrations.turnstile_site_key', 'text', null], 'turnstile_secret' => ['integrations.turnstile_secret', 'text', null],
        'maps_key' => ['integrations.maps_key', 'text', null], 'mail_from_name' => ['mail.from_name', 'text', null], 'mail_from_address' => ['mail.from_address', 'text', null],
        'landing_maintenance' => ['maintenance.landing', 'bool', '0'], 'landing_message' => ['maintenance.landing_message', 'text', null],
        'tenant_from' => ['maintenance.tenant_from', 'text', null], 'tenant_until' => ['maintenance.tenant_until', 'text', null], 'tenant_message' => ['maintenance.tenant_message', 'text', null],
        'terms_page' => ['legal.terms_page', 'text', 'terms'], 'privacy_page' => ['legal.privacy_page', 'text', 'privacy'], 'refund_page' => ['legal.refund_page', 'text', 'refunds'],
        'require_acceptance' => ['legal.require_acceptance', 'bool', '1'], 'legal_version' => ['legal.version', 'text', null],
    ];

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
        $state = [];
        foreach (self::FIELDS as $field => [$key, $type, $default]) {
            $value = $s->get($key, $default);
            $state[$field] = match ($type) {
                'bool' => $value === '1',
                'json' => json_decode((string) $value, true) ?: [],
                default => $value,
            };
        }
        $state['require_approval'] = $s->requiresRestaurantApproval();
        $state['turnstile_secret'] = null;
        $state['maps_key'] = null;
        $this->form->fill($state);
    }

    /** @return list<string> Seller details and support email still missing. */
    private static function missing(): array
    {
        $s = app(Settings::class);

        return array_values(array_filter([
            (string) $s->get('platform.legal_name') === '' ? __('legal name') : null,
            (string) $s->get('platform.address') === '' ? __('address') : null,
            (string) $s->get('platform.tax_id') === '' ? __('tax number (ABN)') : null,
            (string) $s->get('platform.support_email') === '' ? __('support email') : null,
        ]));
    }

    /** @return list<array{label: string, url: string}> Missing setup items, each linking to its tab. */
    private static function missingLinks(): array
    {
        $s = app(Settings::class);
        $url = fn (string $tab): string => static::getUrl().'?tab='.$tab;

        return array_values(array_filter([
            (string) $s->get('platform.legal_name') === '' ? ['label' => __('Legal name'), 'url' => $url('invoicing')] : null,
            (string) $s->get('platform.address') === '' ? ['label' => __('Address'), 'url' => $url('invoicing')] : null,
            (string) $s->get('platform.tax_id') === '' ? ['label' => __('Tax number (ABN)'), 'url' => $url('invoicing')] : null,
            (string) $s->get('platform.support_email') === '' ? ['label' => __('Support email'), 'url' => $url('general')] : null,
        ]));
    }

    public function form(Schema $schema): Schema
    {
        $pages = fn (): array => CmsPage::query()->orderBy('slug')->get()->mapWithKeys(fn (CmsPage $p): array => [$p->slug => $p->title.' ('.parse_url(LandingController::pageUrl($p->slug), PHP_URL_PATH).')'])->all();
        $logo = fn (string $name, string $label) => FileUpload::make($name)->label($label)->image()->disk('public')->directory('branding')->visibility('public')->maxSize(2048);
        $saved = fn (string $key): string => app(Settings::class)->get($key) ? __('Saved. Leave empty to keep it.') : __('Not set');

        $sec = fn (string $title, string $description, array $fields, int $cols = 2): Section => Section::make($title)->description($description)->columns($cols)->schema($fields);

        return $schema->statePath('data')->components([
            // Setup checklist: links straight to the tab with the missing fields.
            View::make('filament.platform.settings-callout')->viewData(['missing' => self::missingLinks()])->visible(fn (): bool => self::missing() !== []),
            Tabs::make()->persistTabInQueryString()->tabs([
                Tab::make(__('General'))->id('general')->schema([
                    $sec(__('Platform'), __('How the platform is reached and how new restaurants start.'), [
                        TextInput::make('support_email')->label(__('Support email'))->email()->maxLength(190),
                        Select::make('default_currency')->label(__('Default currency'))->options(['USD' => 'USD', 'AUD' => 'AUD']),
                        Toggle::make('require_approval')->label(__('Review new restaurants before they go live')),
                    ]),
                ]),
                Tab::make(__('Invoicing'))->id('invoicing')->schema([
                    $sec(__('Seller details'), __('Printed on every invoice. All three are needed for a tax invoice.'), [
                        TextInput::make('legal_name')->label(__('Legal name on invoices'))->maxLength(160)->placeholder(config('app.name')),
                        TextInput::make('tax_id')->label(__('Our tax number (ABN, EIN, VAT)'))->maxLength(40),
                        Textarea::make('address')->label(__('Address'))->rows(3)->maxLength(400),
                    ]),
                    $sec(__('Numbers and tax'), __('Invoice numbering, currencies and GST for Australian customers.'), [
                        Select::make('currencies')->label(__('Currencies offered'))->multiple()->options(['USD' => 'USD', 'AUD' => 'AUD']),
                        TextInput::make('invoice_prefix')->label(__('Invoice prefix'))->maxLength(8)->alphaDash(),
                        TextInput::make('next_number')->label(__('Next invoice number'))->numeric()->minValue(1)->helperText(__('Leave empty to continue from the last one.')),
                        Toggle::make('gst_au')->label(__('GST on SaaS fees for Australian customers (prices include it)'))->inline(false),
                        TextInput::make('gst_rate')->label(__('GST rate %'))->numeric()->minValue(0)->maxValue(30),
                        Textarea::make('tax_labels')->label(__('Tax ID label per country (CC=Label per line)'))->rows(4),
                        Textarea::make('payment_terms')->label(__('Payment terms on invoices'))->rows(4)->maxLength(500),
                        TextInput::make('webhook_days')->label(__('Keep webhook events (days)'))->numeric()->minValue(7)->maxValue(3650),
                    ]),
                ]),
                Tab::make(__('Branding'))->id('branding')->schema([
                    $sec(__('Name and colours'), __('Shown on the landing page, in emails and browser titles.'), [
                        TextInput::make('brand_name')->label(__('Platform name'))->maxLength(60)->placeholder(config('app.name'))->helperText(__('Shown on the landing page, in emails and browser titles.')),
                        ColorPicker::make('primary_color')->label(__('Primary colour (landing buttons)')),
                    ]),
                    $sec(__('Logos'), __('PNG, JPG or SVG up to 2 MB. The email logo appears above the platform name in every email.'), [
                        $logo('logo_light', __('Logo (light background)')), $logo('logo_dark', __('Logo (dark background)')),
                        $logo('favicon', __('Favicon')), $logo('email_logo', __('Email header logo')),
                    ]),
                ]),
                Tab::make(__('Landing & SEO'))->id('landing')->schema([
                    $sec(__('Search engines'), __('Title and description search engines show for the landing page.'), [
                        TextInput::make('seo_title')->label(__('Landing search title'))->maxLength(70),
                        TextInput::make('seo_description')->label(__('Landing search description'))->maxLength(160),
                    ]),
                    $sec(__('Analytics'), __('Tracking on the landing page only.'), [
                        TextInput::make('ga_id')->label(__('Google Analytics ID (landing)'))->placeholder('G-XXXXXXX')->maxLength(40),
                        TextInput::make('meta_pixel')->label(__('Meta Pixel ID (landing)'))->maxLength(40),
                    ]),
                    $sec(__('Social links'), __('Shown in the landing page footer.'), [
                        TextInput::make('social_instagram')->label('Instagram')->url()->maxLength(255),
                        TextInput::make('social_facebook')->label('Facebook')->url()->maxLength(255),
                        TextInput::make('social_linkedin')->label('LinkedIn')->url()->maxLength(255),
                    ]),
                ]),
                Tab::make(__('Domains'))->id('domains')->schema([
                    $sec(__('Domains'), __('Subdomains and custom domains for restaurants.'), [
                        Text::make(__('Central domain: :d (CENTRAL_DOMAIN in .env). Restaurants get {name}.:d.', ['d' => config('dinein.central_domain')]))->columnSpanFull(),
                        Toggle::make('allow_custom')->label(__('Restaurants may connect their own domain')),
                        TextInput::make('cname_target')->label(__('CNAME target shown to owners'))->placeholder((string) config('dinein.dns.cname_target'))->maxLength(190),
                        Textarea::make('reserved')->label(__('Extra reserved subdomains (one per line)'))->rows(5)->columnSpanFull()
                            ->helperText(__('Always reserved: :list …', ['list' => implode(', ', array_slice((array) config('dinein.reserved_subdomains'), 0, 12))])),
                    ], 2),
                ]),
                Tab::make(__('Trials'))->id('trials')->schema([
                    $sec(__('Trials'), __('Trial length, grace periods and what happens after.'), [
                        TextInput::make('trial_days')->label(__('Trial length (days)'))->numeric()->minValue(1)->maxValue(90)->required(),
                        Toggle::make('card_required')->label(__('Card required to start a trial'))->inline(false),
                        TextInput::make('grace_days')->label(__('Grace after a failed payment (days)'))->numeric()->minValue(1)->maxValue(30)->required(),
                        Select::make('after_grace')->label(__('After the grace period'))->options(['read_only' => __('Plan ends; restaurant paused (data kept)'), 'suspend' => __('Also suspend the restaurant')]),
                        TextInput::make('delete_trials_days')->label(__('Delete never-paid trials after (days)'))->numeric()->minValue(14)->helperText(__('Empty = never. Deleted restaurants can be restored for 30 days.')),
                    ], 3),
                ]),
                Tab::make(__('Security'))->id('security')->schema([
                    $sec(__('Security'), __('Sign-in rules for platform staff.'), [
                        Toggle::make('require_2fa')->label(__('Require two-factor for every platform user'))->inline(false)->helperText(__('Until it is set up, the panel only opens the two-factor setup.')),
                        TextInput::make('session_minutes')->label(__('Sign out after inactivity (minutes)'))->numeric()->minValue(5)->maxValue(1440)->required(),
                        TextInput::make('invite_hours')->label(__('Invite link valid (hours)'))->numeric()->minValue(1)->maxValue(336)->required(),
                        TextInput::make('max_failed')->label(__('Failed sign-ins before lock'))->numeric()->minValue(3)->maxValue(20)->required(),
                        TextInput::make('lock_minutes')->label(__('Lock for (minutes)'))->numeric()->minValue(1)->maxValue(1440)->required(),
                        TextInput::make('password_min')->label(__('Minimum password length'))->numeric()->minValue(12)->maxValue(64)->required(),
                        Toggle::make('password_mixed')->label(__('Passwords need upper and lower case and a number'))->inline(false),
                        TextInput::make('audit_days')->label(__('Keep audit log (days)'))->numeric()->minValue(30)->maxValue(3650),
                        Textarea::make('ip_allowlist')->label(__('Allow /admin only from these IPs'))->rows(2)->columnSpan(2)
                            ->helperText(__('Comma-separated IPs or CIDR ranges. Empty = any IP. Your IP now: :ip', ['ip' => request()->ip()])),
                        Toggle::make('allowlist_confirm')->label(__('Save even if it locks me out'))->inline(false),
                    ], 3),
                ]),
                Tab::make(__('Integrations'))->id('integrations')->schema([
                    $sec(__('Integrations'), __('Spam protection, maps and the email sender.'), [
                        TextInput::make('turnstile_site_key')->label(__('Cloudflare Turnstile site key (sign-up and contact forms)'))->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true)->maxLength(100),
                        TextInput::make('turnstile_secret')->label(__('Turnstile secret'))->password()->revealable()->autocomplete('new-password')->extraInputAttributes(Autofill::IGNORE, merge: true)->maxLength(100)->placeholder($saved('integrations.turnstile_secret')),
                        TextInput::make('maps_key')->label(__('Google Maps API key'))->password()->revealable()->autocomplete('new-password')->extraInputAttributes(Autofill::IGNORE, merge: true)->maxLength(100)->placeholder($saved('integrations.maps_key')),
                        TextInput::make('mail_from_name')->label(__('Email "from" name'))->maxLength(80),
                        TextInput::make('mail_from_address')->label(__('Email "from" address'))->email()->maxLength(190),
                    ], 2),
                ]),
                Tab::make(__('Maintenance'))->id('maintenance')->schema([
                    $sec(__('Maintenance'), __('Pause the landing page or the restaurant back offices.'), [
                        Toggle::make('landing_maintenance')->label(__('Landing page and sign-up in maintenance'))->inline(false)->helperText(__('Signed-in platform staff still see the site.')),
                        Textarea::make('landing_message')->label(__('Message'))->rows(2)->maxLength(300),
                        DateTimePicker::make('tenant_from')->label(__('Restaurant back offices closed from')),
                        DateTimePicker::make('tenant_until')->label(__('until'))->after('tenant_from'),
                        Textarea::make('tenant_message')->label(__('Message to restaurants'))->rows(2)->maxLength(300)->columnSpanFull(),
                    ], 2),
                ]),
                Tab::make(__('Legal'))->id('legal')->schema([
                    $sec(__('Legal'), __('Pages restaurants accept at sign-up.'), [
                        Select::make('terms_page')->label(__('Terms of Service page'))->options($pages),
                        Select::make('privacy_page')->label(__('Privacy Policy page'))->options($pages),
                        Select::make('refund_page')->label(__('Refund & Cancellation page'))->options($pages),
                        Toggle::make('require_acceptance')->label(__('Require acceptance at sign-up'))->inline(false),
                        TextInput::make('legal_version')->label(__('Terms version (stored per owner)'))->placeholder(now()->format('Y-m'))->maxLength(20),
                    ], 3),
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->canPlatform('settings.update') ?? false, 403, __('You do not have permission to change platform settings.'));
        $state = $this->form->getState();
        if (trim((string) ($state['ip_allowlist'] ?? '')) !== '' && ! PlatformSecurity::ipAllowed((string) request()->ip(), (string) $state['ip_allowlist']) && empty($state['allowlist_confirm'])) {
            throw ValidationException::withMessages(['data.ip_allowlist' => __('Your current IP (:ip) is not in this list, so you would lock yourself out. Add it, or tick "Save even if it locks me out".', ['ip' => request()->ip()])]);
        }

        $s = app(Settings::class);
        foreach (self::FIELDS as $field => [$key, $type]) {
            if ($field === 'require_approval') {
                continue;
            }
            $v = $state[$field] ?? null;
            $value = match ($type) {
                'bool' => ! empty($v) ? '1' : '0',
                'json' => (string) json_encode(array_values((array) $v)),
                default => is_array($v) ? (string) reset($v) : (trim((string) $v) === '' ? null : trim((string) $v)),
            };
            // An empty secret field keeps the saved secret.
            if ($value === null && in_array($field, ['turnstile_secret', 'maps_key'], true)) {
                continue;
            }
            $s->set($key, $value);
        }
        $s->setRequiresRestaurantApproval((bool) $state['require_approval']);

        Notification::make()->title(__('Saved.'))->success()->send();
        $this->mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testEmail')->label(__('Send test email'))->icon('lucide-send')->color('gray')
                ->authorize(fn (): bool => auth()->user()?->canPlatform('emails.send_test') ?? false)
                ->action(function (): void {
                    $to = (string) auth()->user()?->email;
                    Mail::raw(__('This is a test email from :app.', ['app' => config('app.name')]), fn ($m) => $m->to($to)->subject(__('Test email')));
                    Notification::make()->title(__('Sent to :email (mailer: :mailer).', ['email' => $to, 'mailer' => config('mail.default')]))->success()->send();
                }),
        ];
    }
}
