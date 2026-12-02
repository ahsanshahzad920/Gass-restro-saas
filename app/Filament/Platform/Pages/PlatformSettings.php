<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Http\Middleware\PlatformSecurity;
use App\Support\Settings\PlatformSettings as Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Seller details on invoices, trial and grace lengths, approval of new restaurants and landing SEO. *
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

    /** Form path => settings key. */
    private const array KEYS = [
        'legal_name' => 'platform.legal_name', 'address' => 'platform.address', 'tax_id' => 'platform.tax_id', 'support_email' => 'platform.support_email',
        'trial_days' => 'billing.trial_days', 'grace_days' => 'billing.grace_days',
        'seo_title' => 'landing.seo_title', 'seo_description' => 'landing.seo_description',
        'social_instagram' => 'landing.social_instagram', 'social_facebook' => 'landing.social_facebook', 'social_linkedin' => 'landing.social_linkedin',
        'require_2fa' => 'security.require_2fa', 'session_minutes' => 'security.session_minutes', 'max_failed' => 'security.max_failed_logins',
        'lock_minutes' => 'security.lock_minutes', 'password_min' => 'security.password_min', 'password_mixed' => 'security.password_mixed',
        'invite_hours' => 'security.invite_hours', 'ip_allowlist' => 'security.ip_allowlist',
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
        $state = array_map(fn (string $key): ?string => $s->get($key), self::KEYS);
        $state['require_approval'] = $s->requiresRestaurantApproval();
        $state['trial_days'] ??= '14';
        $state['grace_days'] ??= '7';
        $state = PlatformSecurity::defaults($state);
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
            Section::make(__('Security'))->columns(3)->schema([
                Toggle::make('require_2fa')->label(__('Require two-factor for every platform user'))->inline(false)->helperText(__('Super admins always need it.')),
                TextInput::make('session_minutes')->label(__('Sign out after inactivity (minutes)'))->numeric()->minValue(5)->maxValue(1440)->required(),
                TextInput::make('invite_hours')->label(__('Invite link valid (hours)'))->numeric()->minValue(1)->maxValue(336)->required(),
                TextInput::make('max_failed')->label(__('Failed sign-ins before lock'))->numeric()->minValue(3)->maxValue(20)->required(),
                TextInput::make('lock_minutes')->label(__('Lock for (minutes)'))->numeric()->minValue(1)->maxValue(1440)->required(),
                TextInput::make('password_min')->label(__('Minimum password length'))->numeric()->minValue(12)->maxValue(64)->required(),
                Toggle::make('password_mixed')->label(__('Passwords need upper and lower case and a number'))->inline(false),
                Textarea::make('ip_allowlist')->label(__('Allow the Platform panel only from these IPs'))->rows(2)->columnSpan(2)
                    ->helperText(__('Comma-separated IPs or CIDR ranges, e.g. 203.0.113.4, 10.0.0.0/8. Empty = any IP. Your IP now: :ip', ['ip' => request()->ip()])),
                Toggle::make('allowlist_confirm')->label(__('Save even if it locks me out'))->inline(false)->dehydrated(),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->canPlatform('settings.update') ?? false, 403, __('You do not have permission to change platform settings.'));
        $state = $this->form->getState();
        $state['require_2fa'] = ! empty($state['require_2fa']) ? '1' : '0';
        $state['password_mixed'] = ! empty($state['password_mixed']) ? '1' : '0';
        if (trim((string) ($state['ip_allowlist'] ?? '')) !== '' && ! PlatformSecurity::ipAllowed(request()->ip(), (string) $state['ip_allowlist']) && empty($state['allowlist_confirm'])) {
            throw ValidationException::withMessages(['data.ip_allowlist' => __('Your current IP (:ip) is not in this list, so you would lock yourself out. Add it, or tick "Save even if it locks me out".', ['ip' => request()->ip()])]);
        }
        $s = app(Settings::class);
        foreach (self::KEYS as $field => $key) {
            $value = trim((string) ($state[$field] ?? ''));
            $s->set($key, $value === '' ? null : $value);
        }
        $s->setRequiresRestaurantApproval((bool) $state['require_approval']);
        activity('platform')->causedBy(auth()->user())->event('settings.updated')->withProperties(array_intersect_key($state, self::KEYS))->log('Updated platform settings');

        Notification::make()->title(__('Saved.'))->success()->send();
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
