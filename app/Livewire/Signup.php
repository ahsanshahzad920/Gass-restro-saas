<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\Tenants\CreateTenant;
use App\Billing\BillingException;
use App\Billing\Gateways;
use App\Billing\SubscriptionService;
use App\Enums\BillingInterval;
use App\Enums\PaymentGateway as GatewayKey;
use App\Http\Controllers\LandingController;
use App\Models\Page;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\PlatformCoupon;
use App\Models\Signup as SignupRow;
use App\Models\User;
use App\Notifications\BillingNotice;
use App\Rules\AvailableSubdomain;
use App\Support\Platform\PlatformAlerts;
use App\Support\Settings\PlatformSettings;
use App\Support\Turnstile;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * /signup in three steps: you, your restaurant (with a live web-address check), your plan and how to
 * pay (free trial, card via Stripe or PayPal). Each step is saved to "signups" so an abandoned
 * checkout gets one reminder (billing:lifecycle) and can be resumed from it.
 */
final class Signup extends Component
{
    /** Country => [currency, timezone] for the countries the plans are priced for; others use USD. */
    public const array COUNTRIES = [
        'AU' => ['AUD', 'Australia/Sydney'], 'US' => ['USD', 'America/New_York'], 'NZ' => ['USD', 'Pacific/Auckland'],
        'GB' => ['USD', 'Europe/London'], 'CA' => ['USD', 'America/Toronto'], 'AE' => ['USD', 'Asia/Dubai'], 'PK' => ['USD', 'Asia/Karachi'], 'IN' => ['USD', 'Asia/Kolkata'],
    ];

    public int $step = 1;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $restaurant = '';

    public string $slug = '';

    public bool $slugEdited = false;

    public string $country = 'AU';

    public string $timezone = '';

    #[Url(as: 'plan')]
    public string $plan = '';

    #[Url(as: 'interval')]
    public string $interval = 'monthly';

    #[Url(as: 'currency')]
    public string $currency = '';

    public string $pay = 'trial';

    public string $coupon = '';

    public bool $terms = false;

    public string $captcha = '';

    #[Locked]
    public ?string $signup = null;

    #[Url(as: 'resume')]
    public ?string $resume = null;

    public function mount(): void
    {
        if (! $this->trialWithoutCard() && $this->gateways() !== []) {
            $this->pay = $this->gateways()[0]->value;
        }
        if ($this->resume !== null && ($row = SignupRow::query()->where('ulid', $this->resume)->whereIn('status', ['started', 'checkout', 'abandoned'])->first()) !== null) {
            $this->signup = $row->ulid;
            $this->fill(['email' => $row->email, 'name' => (string) $row->name, 'restaurant' => (string) $row->restaurant, 'slug' => (string) $row->slug, 'slugEdited' => true]);
        }

        if (($user = auth()->user()) instanceof User) {
            $this->name = $user->name;
            $this->email = $user->email;
            $this->step = 2;
        }

        $plans = $this->plans();
        if ($plans->firstWhere('key', $this->plan) === null) {
            $this->plan = (string) ($plans->firstWhere('is_popular', true)->key ?? $plans->first()->key ?? '');
        }
        $this->interval = $this->interval === 'yearly' ? 'yearly' : 'monthly';
        $this->currency = in_array($this->currency, ['USD', 'AUD'], true) ? $this->currency : (self::COUNTRIES[$this->country][0] ?? 'USD');
    }

    /** @return Collection<int, Plan> */
    public function plans(): Collection
    {
        return Plan::query()->where('is_active', true)->orderBy('sort')->with(['prices' => fn ($q) => $q->where('is_active', true)])->get();
    }

    public function price(): ?PlanPrice
    {
        return $this->plans()->firstWhere('key', $this->plan)?->prices
            ->first(fn (PlanPrice $p): bool => $p->interval->value === $this->interval && $p->currency_code === $this->currency);
    }

    /** Trial without a card is offered unless Platform settings require a card (and a gateway is set up). */
    public function trialWithoutCard(): bool
    {
        return app(PlatformSettings::class)->get('billing.card_required') !== '1' || $this->gateways() === [];
    }

    /** @return array<string, string> Label => URL of the legal pages chosen in Platform settings. */
    public function legalLinks(): array
    {
        $s = app(PlatformSettings::class);
        $out = [];
        foreach (['legal.terms_page' => __('Terms of Service'), 'legal.privacy_page' => __('Privacy Policy'), 'legal.refund_page' => __('Refund & Cancellation Policy')] as $key => $label) {
            $slug = $s->get($key, ['legal.terms_page' => 'terms', 'legal.privacy_page' => 'privacy', 'legal.refund_page' => 'refunds'][$key]);
            if ($slug && Page::query()->where('slug', $slug)->where('status', 'published')->exists()) {
                $out[$label] = LandingController::pageUrl($slug);
            }
        }

        return $out;
    }

    /** @return list<GatewayKey> */
    public function gateways(): array
    {
        return app(Gateways::class)->available();
    }

    public function updatedRestaurant(): void
    {
        if (! $this->slugEdited) {
            $this->slug = Str::limit(Str::slug($this->restaurant), 40, '');
            $this->checkSlug();
        }
    }

    public function updatedSlug(): void
    {
        $this->slugEdited = $this->slug !== '';
        $this->checkSlug();
    }

    public function updatedCountry(): void
    {
        $this->currency = self::COUNTRIES[$this->country][0] ?? 'USD';
    }

    public function checkSlug(): void
    {
        $this->slug = Str::lower(trim($this->slug));
        $this->resetErrorBag('slug');
        if ($this->slug !== '') {
            $this->validateOnly('slug', ['slug' => ['required', 'string', new AvailableSubdomain]], [], ['slug' => __('web address')]);
        }
    }

    public function next(): void
    {
        if ($this->step === 1) {
            $this->email = Str::lower(trim($this->email));
            $this->validate([
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', Password::defaults()],
            ], [], ['email' => __('email')]);
        } elseif ($this->step === 2) {
            $this->slug = Str::lower(trim($this->slug));
            $this->validate([
                'restaurant' => ['required', 'string', 'max:120'],
                'slug' => ['required', 'string', new AvailableSubdomain],
                'country' => ['required', 'in:'.implode(',', array_keys(self::COUNTRIES)).',OTHER'],
            ], [], ['slug' => __('web address'), 'restaurant' => __('restaurant name')]);
        }

        $this->track('started');
        $this->step = min(3, $this->step + 1);
    }

    public function back(): void
    {
        $this->step = max(auth()->check() ? 2 : 1, $this->step - 1);
    }

    public function submit(): void
    {
        $key = 'signup:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['pay' => __('Too many attempts. Try again in :n minutes.', ['n' => (int) ceil(RateLimiter::availableIn($key) / 60)])]);
        }

        $gateways = array_map(fn (GatewayKey $g): string => $g->value, $this->gateways());
        $this->validate([
            'plan' => ['required', 'exists:plans,key'],
            'interval' => ['required', 'in:monthly,yearly'],
            'currency' => ['required', 'in:USD,AUD'],
            'pay' => ['required', 'in:'.implode(',', [...($this->trialWithoutCard() ? ['trial'] : []), ...$gateways])],
            'coupon' => ['nullable', 'string', 'max:32'],
            'terms' => app(PlatformSettings::class)->get('legal.require_acceptance', '1') === '1' ? ['accepted'] : ['boolean'],
        ]);
        if (! Turnstile::passes(request(), $this->captcha)) {
            throw ValidationException::withMessages(['terms' => __('Please confirm you are not a robot.')]);
        }
        $price = $this->price() ?? throw ValidationException::withMessages(['plan' => __('That plan is not offered in :currency.', ['currency' => $this->currency])]);
        $coupon = PlatformCoupon::findUsable($this->coupon, $price);
        if ($this->coupon !== '' && $coupon === null) {
            throw ValidationException::withMessages(['coupon' => __('That coupon is not valid for this plan.')]);
        }
        RateLimiter::hit($key, 3600);

        try {
            [$user, $tenant] = DB::transaction(function (): array {
                $user = auth()->user() ?? User::query()->create(['name' => $this->name, 'email' => $this->email, 'password' => $this->password, 'locale' => app()->getLocale()]);
                $tenant = app(CreateTenant::class)->handle($user, $this->restaurant, $this->slug);
                [$currency, $zone] = self::COUNTRIES[$this->country] ?? ['USD', 'UTC'];
                $tenant->forceFill([
                    'country_code' => $this->country === 'OTHER' ? null : $this->country,
                    'currency_code' => $currency,
                    'timezone' => in_array($this->timezone, timezone_identifiers_list(), true) ? $this->timezone : $zone,
                ])->save();

                return [$user, $tenant];
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => __('That web address or email was just taken. Please try another.')]);
        }

        if ($this->terms) {
            $user->forceFill(['terms_version' => app(PlatformSettings::class)->get('legal.version') ?: now()->format('Y-m'), 'terms_accepted_at' => now()])->save();
        }
        PlatformAlerts::send('signup', __('New restaurant: :name', ['name' => $tenant->name]), $user->email, url('admin/tenants'), 'tenants.view_any');

        if (! auth()->check()) {
            event(new Registered($user));
            Auth::login($user);
            session()->regenerate();
        }

        $service = app(SubscriptionService::class);
        $trial = $service->startTrial($tenant, $price);
        $user->notify(new BillingNotice('welcome', $tenant, ['trial' => $trial->trial_ends_at?->toFormattedDateString()]));
        $this->track($this->pay === 'trial' ? 'completed' : 'checkout', $tenant->id, $price->id);

        if ($this->pay === 'trial') {
            $this->redirect(route('filament.restaurant.pages.getting-started', $tenant->slug));

            return;
        }

        try {
            // The trial keeps running; the first charge waits until it ends.
            $this->redirect($service->checkout($tenant, $price, GatewayKey::from($this->pay), $coupon));
        } catch (BillingException $e) {
            report($e);
            session()->flash('billing', 'pending');
            $this->redirect(route('filament.restaurant.pages.billing', $tenant->slug));
        }
    }

    private function track(string $status, ?int $tenantId = null, ?int $priceId = null): void
    {
        $row = $this->signup !== null ? SignupRow::query()->where('ulid', $this->signup)->first() : null;
        $row ??= new SignupRow(['email' => $this->email]);
        $row->fill(array_filter([
            'email' => $this->email, 'name' => $this->name, 'restaurant' => $this->restaurant ?: null, 'slug' => $this->slug ?: null,
            'gateway' => $this->pay === 'trial' ? null : $this->pay, 'status' => $status, 'tenant_id' => $tenantId, 'plan_price_id' => $priceId, 'ip' => request()->ip(),
        ], fn ($v): bool => $v !== null && $v !== ''))->save();
        $this->signup = $row->ulid;
    }

    public function render(): View
    {
        return view('livewire.signup', [
            'plans' => $this->plans(),
            'selected' => $this->price(),
            'gatewayList' => $this->gateways(),
            'domain' => (string) config('dinein.central_domain'),
            'yearlyOf' => fn (Plan $p): ?PlanPrice => $p->prices->first(fn (PlanPrice $x): bool => $x->interval === BillingInterval::Yearly && $x->currency_code === $this->currency),
        ]);
    }
}
