<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Enums\TextDirection;
use App\Models\Currency;
use App\Models\Language;
use App\Models\Order;
use App\Models\Tenant;
use App\Support\Money\CurrencyStyle;
use App\Support\Settings\TenantSettings;
use BackedEnum;
use DateTimeZone;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Languages, default language, timezone, formats and currency. Currency locks after the first order.
 *
 * @property-read Schema $form
 */
class Localization extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-languages';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 70;

    protected static ?string $slug = 'localization';

    protected string $view = 'filament.restaurant.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Languages and region');
    }

    public function getTitle(): string
    {
        return __('Languages and region');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('localization.edit') ?? false;
    }

    private function tenant(): Tenant
    {
        return Tenant::query()->findOrFail(tenant()?->getTenantKey());
    }

    public function currencyLocked(): bool
    {
        return Order::query()->exists();
    }

    public function mount(): void
    {
        $tenant = $this->tenant();
        $settings = app(TenantSettings::class);

        $this->form->fill([
            'languages' => $settings->get('locale.content_languages'),
            'locale' => $tenant->locale,
            'timezone' => $tenant->timezone,
            'date_format' => $settings->get('locale.date_format'),
            'time_format' => $settings->get('locale.time_format'),
            'currency' => $tenant->currency_code,
            'money_position' => $settings->get('money.position'),
            'money_decimals' => (string) $settings->get('money.decimals'),
            'money_thousands' => $settings->get('money.thousands'),
            'money_show_code' => (bool) $settings->get('money.show_code'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $languages = Language::query()->where('is_active', true)->orderBy('sort')->get();
        $label = fn (Language $l): string => $l->native_name.($l->direction === TextDirection::RightToLeft ? ' · '.__('right to left') : '');
        $example = fn (string $format): string => now()->setDate(2026, 12, 24)->setTime(19, 30)->format($format);

        return $schema->statePath('data')->components([
            Section::make(__('Languages'))->columns(2)->schema([
                CheckboxList::make('languages')->label(__('Languages for menus and content'))->required()
                    ->options($languages->mapWithKeys(fn (Language $l) => [$l->code => $label($l)])->all())
                    ->helperText(__('Arabic and Urdu turn the layout right to left automatically.')),
                Select::make('locale')->label(__('Default language'))->native()->required()
                    ->options($languages->mapWithKeys(fn (Language $l) => [$l->code => $label($l)])->all()),
            ]),
            Section::make(__('How money is written'))->columns(2)->schema([
                Select::make('money_position')->label(__('Currency symbol'))->native()->required()->options(['before' => __('Before the amount ($12.00)'), 'after' => __('After the amount (12.00 Rs)')]),
                Select::make('money_decimals')->label(__('Decimal places shown'))->native()->required()->options(['auto' => __('Automatic (2 for dollars, 0 for rupees)'), '0' => '0 (1,200)', '1' => '1', '2' => '2 (1,200.00)', '3' => '3'])
                    ->helperText(__('Prices are still kept to the cent; this only changes how they are shown.')),
                Select::make('money_thousands')->label(__('Thousands separator'))->native()->required()->options(['comma' => '1,000', 'dot' => '1.000', 'space' => '1 000', 'none' => '1000']),
                Toggle::make('money_show_code')->label(__('Show currency code'))->helperText(__('A$, US$ or C$ instead of $, where "$" alone could be confused.')),
            ]),
            Section::make(__('Region'))->columns(2)->schema([
                Select::make('timezone')->label(__('Timezone'))->searchable()->required()
                    ->options(array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers())),
                Select::make('currency')->label(__('Currency'))->native()->required()
                    ->options(fn (): array => collect(CurrencyStyle::supported())->mapWithKeys(fn (array $c, string $code) => [$code => $c['flag'].' '.$code.' · '.__($c['name'])])
                        ->union(Currency::query()->whereKey($this->tenant()->currency_code)->get()->mapWithKeys(fn (Currency $c) => [$c->code => $c->code.' · '.$c->name]))->all())
                    ->disabled(fn (): bool => $this->currencyLocked())
                    ->helperText(fn (): string => $this->currencyLocked()
                        ? __('Locked: this restaurant already has orders. Every past order, payment, gift card and report is in this currency and is never converted, so changing it would make the old totals wrong.')
                        : __('One currency per restaurant. It locks after the first order.')),
                Select::make('date_format')->label(__('Date format'))->native()->required()
                    ->options(collect(['d/m/Y', 'm/d/Y', 'Y-m-d', 'd M Y'])->mapWithKeys(fn ($f) => [$f => $example($f)])->all()),
                Select::make('time_format')->label(__('Time format'))->native()->required()
                    ->options(collect(['H:i', 'g:i a'])->mapWithKeys(fn ($f) => [$f => $example($f)])->all()),
            ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $tenant = $this->tenant();

        if (! in_array($state['locale'], $state['languages'], true)) {
            throw ValidationException::withMessages(['data.locale' => __('The default language must be one of the content languages.')]);
        }

        DB::transaction(function () use ($state, $tenant): void {
            $settings = app(TenantSettings::class);
            $settings->set('locale.content_languages', array_values($state['languages']));
            $settings->set('locale.date_format', $state['date_format']);
            $settings->set('locale.time_format', $state['time_format']);
            $settings->set('money.position', $state['money_position']);
            $settings->set('money.decimals', (string) $state['money_decimals']);
            $settings->set('money.thousands', $state['money_thousands']);
            $settings->set('money.show_code', (bool) $state['money_show_code']);

            $changes = ['locale' => $state['locale'], 'timezone' => $state['timezone']];
            if (isset($state['currency']) && $state['currency'] !== $tenant->currency_code) {
                if (Order::query()->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['data.currency' => __('The currency cannot change after the first order.')]);
                }
                $changes['currency_code'] = $state['currency'];
            }

            $tenant->forceFill($changes)->save();
            // The restaurant in memory for this request follows too, so prices on this page change at once.
            tenant()?->forceFill($changes);
            activity('settings')->causedBy(auth()->user())->performedOn($tenant)->event('localization.saved')->withProperties(['attributes' => $changes])->log('Languages and region saved');
        });

        Notification::make()->success()->title(__('Saved'))->send();
    }
}
