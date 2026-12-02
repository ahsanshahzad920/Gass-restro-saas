<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Http\Middleware\PlatformSecurity;
use App\Models\AuthLog;
use App\Models\User;
use App\Support\Platform\AccessManager;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use UnitEnum;

/** Every platform user: profile, password, two-factor, sessions, sign-in history and email preferences. No permission needed. */
class MyAccount extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-circle-user';

    protected static string|UnitEnum|null $navigationGroup = 'Users & Access';

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'my-account';

    protected string $view = 'filament.platform.my-account';

    /** Preference key => [label, permission that makes it relevant]. */
    public const array NOTIFICATIONS = [
        'payment_failed' => ['Failed subscription payments', 'payments.view_any'],
        'new_signup' => ['New restaurant sign-ups', 'tenants.view_any'],
        'webhook_failed' => ['Failed payment webhooks', 'system_health.view'],
        'tenant_review' => ['Restaurants waiting for review', 'tenants.view_any'],
    ];

    public string $name = '';

    public ?string $phone = null;

    public string $timezone = 'UTC';

    public string $locale = 'en';

    public string $current = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** @var list<string> */
    public array $notify = [];

    public static function permissionKey(): ?string
    {
        return null;
    }

    public static function getNavigationLabel(): string
    {
        return __('My account');
    }

    public function getTitle(): string
    {
        return __('My account');
    }

    private function me(): User
    {
        /** @var User */
        return auth()->user();
    }

    public function mount(): void
    {
        $me = $this->me();
        $this->fill(['name' => $me->name, 'phone' => $me->phone, 'timezone' => $me->timezone, 'locale' => $me->locale, 'notify' => (array) ($me->preferences['platform_notifications'] ?? [])]);
        if (session('notice')) {
            Notification::make()->title((string) session('notice'))->warning()->send();
        }
    }

    /** @return array<string, string> */
    public function notificationOptions(): array
    {
        $out = [];
        foreach (self::NOTIFICATIONS as $key => [$label, $permission]) {
            if ($this->me()->canPlatform($permission)) {
                $out[$key] = __($label);
            }
        }

        return $out;
    }

    public function saveProfile(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:32'],
            'timezone' => ['required', 'timezone'], 'locale' => ['required', 'in:en,ar,ur'],
            'notify' => ['array'], 'notify.*' => ['in:'.implode(',', array_keys(self::NOTIFICATIONS))],
        ]);
        $me = $this->me();
        $me->fill(['name' => $data['name'], 'phone' => $data['phone'], 'timezone' => $data['timezone'], 'locale' => $data['locale']]);
        $me->preferences = [...(array) $me->preferences, 'tz_set' => true, 'platform_notifications' => array_values(array_intersect($data['notify'], array_keys($this->notificationOptions())))];
        $me->save();
        Notification::make()->title(__('Saved.'))->success()->send();
    }

    public function changePassword(): void
    {
        $this->validate([
            'current' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', 'different:current', PlatformSecurity::passwordRule()],
        ]);
        $me = $this->me();
        $me->forceFill(['password' => Hash::make($this->password), 'must_change_password' => false])->save();
        Auth::guard('web')->login($me); // keep this session valid for AuthenticateSession
        app(AccessManager::class)->log($me, $me, 'user.password_changed', 'Changed own password');
        $this->reset('current', 'password', 'password_confirmation');
        Notification::make()->title(__('Password changed.'))->success()->send();
    }

    /** @return Collection<int, \stdClass> */
    public function sessions(): Collection
    {
        return DB::table('sessions')->where('user_id', $this->me()->id)->orderByDesc('last_activity')->get(['id', 'ip_address', 'user_agent', 'last_activity']);
    }

    /** @return Collection<int, AuthLog> */
    public function logins(): Collection
    {
        return AuthLog::query()->where('user_id', $this->me()->id)->latest('created_at')->limit(50)->get();
    }

    public function revokeSession(string $id): void
    {
        abort_if($id === session()->getId(), 422, __('This is your current session. Sign out instead.'));
        DB::table('sessions')->where('id', $id)->where('user_id', $this->me()->id)->delete();
        Notification::make()->title(__('Session ended.'))->success()->send();
    }
}
