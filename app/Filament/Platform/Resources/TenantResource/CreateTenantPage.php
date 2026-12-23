<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\TenantResource;

use App\Actions\Tenants\CreateTenant;
use App\Billing\SubscriptionService;
use App\Enums\BillingInterval;
use App\Enums\TenantStatus;
use App\Filament\Platform\Resources\TenantResource;
use App\Livewire\Signup;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\User;
use App\Rules\AvailableSubdomain;
use App\Support\Platform\OwnerInvite;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Create a restaurant for a customer: owner account (invited by email), web address, country and how it starts. */
class CreateTenantPage extends CreateRecord
{
    protected static string $resource = TenantResource::class;

    public function mount(): void
    {
        parent::mount();
        // Pre-filled from a contact/demo request ("Convert to restaurant").
        $this->form->fill(array_filter([
            'name' => request()->query('restaurant'), 'owner_name' => request()->query('name'), 'owner_email' => request()->query('email'),
            'slug' => request()->query('restaurant') ? Str::limit(Str::slug((string) request()->query('restaurant')), 40, '') : null,
            'country' => 'AU', 'currency' => 'AUD', 'start' => 'trial', 'trial_days' => 14,
        ], fn ($v) => $v !== null));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Restaurant'))->columns(2)->schema([
                TextInput::make('name')->label(__('Restaurant name'))->required()->maxLength(120)->live(onBlur: true)
                    ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => $get('slug') ? null : $set('slug', Str::limit(Str::slug((string) $state), 40, '')))
                    ->helperText(function (?string $state): ?HtmlString {
                        if ($state === null || trim($state) === '') {
                            return null;
                        }
                        $other = \App\Models\Tenant::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim($state))])->first();

                        return $other === null ? null : new HtmlString('<span class="text-warning-600">'.e(__('“:name” already uses this name (:host). This is only a warning.', ['name' => $other->name, 'host' => $other->slug.'.'.config('dinein.central_domain')])).'</span>');
                    }),
                TextInput::make('slug')->label(__('Web address'))->required()->live(debounce: 500)->suffix('.'.config('dinein.central_domain'))
                    ->rules([new AvailableSubdomain])->dehydrateStateUsing(fn ($state) => Str::lower(trim((string) $state)))
                    ->helperText(__('Checked as you type.'))->columnSpanFull(),
                Select::make('country')->label(__('Country'))->required()->options(['AU' => 'Australia', 'US' => 'United States', 'NZ' => 'New Zealand', 'GB' => 'United Kingdom', 'CA' => 'Canada', 'AE' => 'United Arab Emirates', 'PK' => 'Pakistan', 'IN' => 'India']),
                // Changing the plan currency clears a now-mismatched plan choice (options filter by currency).
                Select::make('currency')->label(__('Plan currency'))->required()->options(['AUD' => 'AUD', 'USD' => 'USD'])->live()
                    ->afterStateUpdated(fn (Set $set) => $set('price', null)),
            ]),
            Section::make(__('Owner'))->columns(2)->description(__('They get an email to set their password. Existing accounts are reused.'))->schema([
                TextInput::make('owner_name')->label(__('Name'))->required()->maxLength(120),
                TextInput::make('owner_email')->label(__('Email'))->email()->required()->maxLength(190),
            ]),
            Section::make(__('Start with'))->columns(2)->schema([
                Radio::make('start')->label('')->required()->live()->options(['trial' => __('Free trial'), 'plan' => __('Paid plan (pays by bank transfer or adds a card later)'), 'comp' => __('Complimentary plan')]),
                Select::make('price')->label(__('Plan'))->required()
                    ->options(fn (Get $get): array => PlanPrice::query()->with('plan')->where('is_active', true)->where('currency_code', $get('currency') ?: 'AUD')->get()
                        ->mapWithKeys(fn (PlanPrice $p): array => [$p->id => $p->plan->name.' · '.$p->amount()->format().' / '.$p->interval->value])->all()),
                TextInput::make('trial_days')->label(__('Trial days'))->numeric()->minValue(1)->maxValue(90)->visible(fn (Get $get): bool => $get('start') === 'trial'),
                DatePicker::make('comp_until')->label(__('Free until'))->minDate(now()->addDay())->visible(fn (Get $get): bool => $get('start') === 'comp')->required(fn (Get $get): bool => $get('start') === 'comp'),
                TextInput::make('comp_reason')->label(__('Reason (logged)'))->maxLength(255)->visible(fn (Get $get): bool => $get('start') === 'comp')->required(fn (Get $get): bool => $get('start') === 'comp'),
            ]),
        ])->statePath('data');
    }

    protected function handleRecordCreation(array $data): Model
    {
        $email = Str::lower(trim($data['owner_email']));
        $created = false;

        $tenant = DB::transaction(function () use ($data, $email, &$created) {
            $owner = User::query()->where('email', $email)->first();
            if ($owner === null) {
                $owner = User::query()->create(['name' => $data['owner_name'], 'email' => $email, 'password' => Str::password(40)]);
                $owner->forceFill(['email_verified_at' => now()])->save();
                $created = true;
            }
            $tenant = app(CreateTenant::class)->handle($owner, $data['name'], $data['slug']);
            [, $zone] = Signup::COUNTRIES[$data['country']] ?? ['USD', 'UTC'];
            $tenant->forceFill(['country_code' => $data['country'], 'currency_code' => $data['currency'], 'timezone' => $zone])->save();

            return $tenant;
        });

        $price = PlanPrice::query()->with('plan')->findOrFail($data['price']);
        $service = app(SubscriptionService::class);
        match ($data['start']) {
            'trial' => $service->startTrial($tenant, $price, (int) ($data['trial_days'] ?: 14)),
            'comp' => $service->giveComplimentary($tenant, $price, CarbonImmutable::parse($data['comp_until'])->endOfDay(), (string) $data['comp_reason'], auth()->user()),
            default => $tenant->run(function () use ($price): void {
                $s = new Subscription(['plan_id' => $price->plan_id, 'plan_price_id' => $price->id, 'interval' => $price->interval, 'currency_code' => $price->currency_code, 'gateway' => 'offline']);
                $s->forceFill(['status' => 'active', 'amount_minor' => $price->amount_minor, 'current_period_starts_at' => now(),
                    'current_period_ends_at' => $price->interval === BillingInterval::Yearly ? now()->addYear() : now()->addMonth()])->save();
            }),
        };
        $tenant->forceFill(['status' => TenantStatus::Active])->save();

        if ($created) {
            OwnerInvite::send($email, $tenant->name);
        }
        activity('platform')->causedBy(auth()->user())->performedOn($tenant)->event('tenant.created')->withProperties(['start' => $data['start'], 'price' => $price->id])->log('Created restaurant '.$tenant->name.' by hand');

        return $tenant;
    }

    protected function getRedirectUrl(): string
    {
        return TenantResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
