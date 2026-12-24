<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Tenants\CreateTenant;
use App\Enums\MembershipStatus;
use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Models\Branch;
use App\Models\Integration;
use App\Models\Membership;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\OnlineMenu;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\TenantModules;
use App\Support\Settings\TenantSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Original demo data: an African restaurant in Melbourne (AUD, GST included, two branches)
 * and a second restaurant that proves isolation. Safe to run more than once.
 *
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public const string PASSWORD = '12345678';

    /** @var list<int> restaurants created by this run */
    private array $created = [];

    public function run(): void
    {
        // Demo passwords and the demo print-agent token must never exist on a live platform.
        if (app()->environment('production')) {
            throw new \RuntimeException('DemoSeeder does not run in production.');
        }

        $this->call(DatabaseSeeder::class);

        $baobab = $this->restaurant('baobab-table', 'Baobab Table', 'owner@example.com', 'Amara Okafor', 'AUD', 'Australia/Melbourne', 'AU');
        $baobabIsNew = $this->isNew($baobab);
        // The demo plan first: a new restaurant starts on a starter plan that allows one branch,
        // and the block below opens a second one.
        $this->allModules($baobab);
        $baobab->run(function () use ($baobab, $baobabIsNew): void {
            // An existing restaurant keeps its own branch details and settings.
            if ($baobabIsNew) {
                Branch::query()->where('is_default', true)->update([
                    'name' => 'Fitzroy', 'slug' => 'fitzroy', 'city' => 'Fitzroy', 'region' => 'VIC', 'postal_code' => '3065', 'country_code' => 'AU',
                    'timezone' => 'Australia/Melbourne', 'tax_number' => '51 824 753 556', 'receipt_footer' => 'Thank you for eating with us.',
                ]);
            }
            Branch::query()->firstOrCreate(['slug' => 'footscray'], [
                'name' => 'Footscray', 'city' => 'Footscray', 'region' => 'VIC', 'postal_code' => '3011', 'country_code' => 'AU',
                'timezone' => 'Australia/Melbourne', 'tax_number' => '51 824 753 556', 'is_active' => true,
            ]);
            Tax::query()->firstOrCreate(['name' => 'GST'], ['rate' => '10.0000', 'is_inclusive' => true, 'is_default' => true, 'is_active' => true]);
            if ($baobabIsNew) {
                app(TenantSettings::class)->set('taxes.inclusive', true);
                app(TenantSettings::class)->set('locale.content_languages', ['en', 'ar', 'ur']);
            }

            $this->staff($baobab, 'manager@example.com', 'Kwame Mensah', TenantRole::Manager);
            $this->staff($baobab, 'cashier@example.com', 'Zanele Dube', TenantRole::Cashier);
            $this->staff($baobab, 'kitchen@example.com', 'Tunde Bello', TenantRole::Kitchen);
            $this->staff($baobab, 'waiter@example.com', 'Grace Mwangi', TenantRole::Waiter);
        });

        $baobab->run(function (): void {
            Demo\CatalogDemo::run();
            Demo\FloorsDemo::run();
            Demo\OrdersDemo::run();
            Demo\PosDemo::run();
            Demo\InventoryDemo::run();
            Demo\ReservationsDemo::run();
            Demo\GrowthDemo::run();
            Demo\HistoryDemo::run();
            Demo\LoyaltyExtrasDemo::run();
            Demo\SettingsDemo::run();
            Demo\HrDemo::run();
            Demo\WebsiteDemo::run();
            if (! OnlineMenu::query()->exists()) {
                foreach (Menu::query()->orderBy('sort')->get() as $i => $menu) {
                    OnlineMenu::query()->create(['menu_id' => $menu->id, 'name' => $menu->getTranslation('name', 'en'), 'slug' => Str::slug($menu->getTranslation('name', 'en')), 'is_active' => true, 'is_default' => $i === 0]);
                }
            }
            if (! Integration::query()->exists()) {
                Integration::query()->create(['provider' => 'uber_eats', 'driver' => 'fake', 'is_enabled' => true, 'branch_id' => Branch::query()->where('is_default', true)->value('id'), 'config' => ['store_id' => 'demo-store']]);
            }
            // more demo data per module below
        });

        $other = $this->restaurant('harbour-noodles', 'Harbour Noodle Bar', 'other-owner@example.com', 'Mei Lin', 'PKR', 'Asia/Karachi', 'PK');
        $otherIsNew = $this->isNew($other);
        $other->run(function () use ($otherIsNew): void {
            if ($otherIsNew) {
                Tax::query()->where('name', 'GST')->update(['name' => 'Sales tax', 'rate' => '16.0000']);
                app(TenantSettings::class)->set('money.decimals', '0');
                app(TenantSettings::class)->set('taxes.inclusive', true);
            }
            Tax::query()->firstOrCreate(['name' => 'Sales tax'], ['rate' => '16.0000', 'is_inclusive' => true, 'is_default' => true, 'is_active' => true]);
            if (! MenuItem::query()->exists()) {
                $category = MenuCategory::query()->create(['name' => ['en' => 'Noodles'], 'is_active' => true]);
                foreach ([['Beef chow mein', 145000], ['Chicken ramen', 165000], ['Veg dumplings', 89000]] as [$name, $price]) {
                    MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => $name], 'price_minor' => $price, 'is_active' => true]);
                }
                Menu::query()->create(['name' => ['en' => 'Menu'], 'is_active' => true])->categories()->sync([$category->id]);
            }
        });

        // One demo restaurant per website theme (photos: php artisan website:demo-images {theme}).
        foreach ([
            ['saffron-house', 'Saffron House', 'saffron@example.com', 'Ravi Menon', 'AUD', 'Australia/Sydney', 'AU'],
            ['sweet-swirl', 'Sweet Swirl', 'swirl@example.com', 'Nina Ortiz', 'USD', 'America/Los_Angeles', 'US'],
            ['stackd-burgers', "Stack'd Burgers", 'stackd@example.com', 'Jay Brooks', 'USD', 'America/Chicago', 'US'],
            ['avenue-bistro', 'Avenue', 'avenue@example.com', 'Claire Dubois', 'USD', 'America/Los_Angeles', 'US'],
            ['sports-bar', 'The Back Nine', 'backnine@example.com', 'Danny Walsh', 'USD', 'America/Chicago', 'US'],
        ] as [$slug, $name, $email, $owner, $currency, $zone, $country]) {
            $tenant = $this->restaurant($slug, $name, $email, $owner, $currency, $zone, $country);
            $this->allModules($tenant);
            $spec = Demo\ThemeDemo::specs()[$slug];
            $tenant->run(fn () => Demo\ThemeDemo::run($spec));
            // The sports-bar theme fills its own sections (events, specials, drinks) from the saved settings.
            if (($spec['theme'] ?? null) === 'sportsbar') {
                $tenant->run(fn () => Demo\SportsBarDemo::run());
            }
            // About 60 days of trading so the back-office dashboard shows real numbers.
            $tenant->run(fn () => Demo\ThemeHistoryDemo::run($slug));
        }

        // The SaaS side: platform staff, 16 subscribed restaurants and a year of invoices.
        Demo\SaasDemo::run();
    }

    /** A demo plan with every module, so every screen can be tried. */
    private function allModules(Tenant $tenant): void
    {
        $features = [];
        foreach (app(ModuleRegistry::class)->all() as $module) {
            if ($module->feature !== null) {
                $features[$module->feature] = true;
            }
        }
        // "*" keeps the demo plan on every module, including ones added later.
        $features['*'] = true;

        $plan = Plan::query()->updateOrCreate(['key' => 'demo-all'], ['type' => 'complimentary', 'name' => ['en' => 'Complimentary / Partner (all modules)'], 'limits' => [], 'features' => $features, 'is_active' => false]);
        $price = PlanPrice::query()->firstOrCreate(['plan_id' => $plan->id, 'interval' => 'monthly', 'currency_code' => 'AUD'], ['amount_minor' => 0, 'is_active' => true]);
        PlanPrice::query()->firstOrCreate(['plan_id' => $plan->id, 'interval' => 'monthly', 'currency_code' => 'USD'], ['amount_minor' => 0, 'is_active' => true]);

        $tenant->run(fn () => Subscription::query()->where('status', 'active')->exists() || (new Subscription)->forceFill([
            'plan_id' => $plan->id, 'plan_price_id' => $price->id, 'status' => 'active', 'interval' => 'monthly', 'currency_code' => 'AUD',
            'amount_minor' => 0, 'gateway' => 'offline', 'current_period_starts_at' => now(),
        ])->save());
        app(TenantModules::class)->forget();
    }

    private function user(string $email, string $name): User
    {
        return User::query()->where('email', $email)->first()
            ?? User::factory()->create(['email' => $email, 'name' => $name, 'password' => self::PASSWORD, 'email_verified_at' => now()]);
    }

    private function restaurant(string $slug, string $name, string $email, string $owner, string $currency, string $timezone, string $country): Tenant
    {
        $tenant = Tenant::query()->where('slug', $slug)->first();
        if ($tenant !== null) {
            // An existing restaurant keeps its own demo flag, status, currency and time zone.
            return $tenant;
        }

        $tenant = app(CreateTenant::class)->handle($this->user($email, $owner), $name, $slug);
        $this->created[] = $tenant->id;

        // Baobab Table is a real client restaurant: never flagged as demo.
        $tenant->forceFill(['is_demo' => $slug !== 'baobab-table', 'status' => TenantStatus::Active, 'currency_code' => $currency, 'timezone' => $timezone, 'country_code' => $country])->save();

        return $tenant;
    }

    /** Whether this run created the restaurant (only new restaurants get demo branch details and settings). */
    private function isNew(Tenant $tenant): bool
    {
        return in_array($tenant->id, $this->created, true);
    }

    private function staff(Tenant $tenant, string $email, string $name, TenantRole $role): void
    {
        $user = $this->user($email, $name);

        // Existing staff keep their roles; only a new membership gets the demo role.
        if (Membership::query()->where('user_id', $user->id)->exists()) {
            return;
        }

        (new Membership)->forceFill(['user_id' => $user->id, 'status' => MembershipStatus::Active])->save();
        $user->unsetRelation('roles')->syncRoles([$role->value]);
        $user->unsetRelation('roles');
    }
}
