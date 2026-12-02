<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Billing\Metrics;
use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/** Platform overview. One filter bar (range, currency, include demo data) drives every widget. */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm, HasPlatformPermission;

    protected static ?string $permission = 'dashboard.access';

    public function getTitle(): string
    {
        return __('Platform overview');
    }

    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 2];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(['default' => 1, 'sm' => 2, 'lg' => 5])->schema([
                Select::make('range')->label(__('Period'))->options(['30d' => __('Last 30 days'), '90d' => __('Last 90 days'), '12m' => __('Last 12 months'), 'custom' => __('Custom')])->default('12m')->selectablePlaceholder(false)->live()->extraFieldWrapperAttributes(['style' => 'min-width: 140px']),
                DatePicker::make('from')->label(__('From'))->visible(fn (Get $get): bool => $get('range') === 'custom'),
                DatePicker::make('until')->label(__('Until'))->visible(fn (Get $get): bool => $get('range') === 'custom'),
                Select::make('currency')->label(__('Currency'))->options(fn (): array => array_combine($c = app(Metrics::class)->currencies(), $c) ?: ['USD' => 'USD'])->default('AUD')->selectablePlaceholder(false)->extraFieldWrapperAttributes(['style' => 'min-width: 140px']),
                View::make('filament.platform.demo-note')->columnSpanFull()->visible(fn (Get $get): bool => ! $get('demo') && self::onlyDemoData()),
                Toggle::make('demo')->label(__('Include demo data'))->inline(false)->live()
                    // Off by default; each person's choice is remembered on their account.
                    ->default(fn (): bool => (bool) (auth()->user()?->preferences['dashboard_demo'] ?? false))
                    ->afterStateUpdated(function (bool $state): void {
                        $user = auth()->user();
                        $user?->forceFill(['preferences' => ['dashboard_demo' => $state] + (array) $user->preferences])->save();
                    }),
            ]),
        ]);
    }

    /** True when there are restaurants but every one is demo or test data, so "demo off" would show only zeros. */
    public static function onlyDemoData(): bool
    {
        return once(fn (): bool => Tenant::query()->exists() && ! Tenant::query()->where('is_demo', false)->where('is_test', false)->exists());
    }

    /**
     * @param  array<string, mixed>|null  $filters
     * @return array{from: CarbonImmutable, until: CarbonImmutable, months: int, currency: string, metrics: Metrics}
     */
    public static function resolve(?array $filters): array
    {
        $f = $filters ?? [];
        $until = now()->toImmutable();
        $from = match ($f['range'] ?? '12m') {
            '30d' => $until->subDays(30),
            '90d' => $until->subDays(90),
            'custom' => isset($f['from']) ? CarbonImmutable::parse($f['from']) : $until->subYear(),
            default => $until->startOfMonth()->subMonths(11),
        };
        if (($f['range'] ?? null) === 'custom' && isset($f['until'])) {
            $until = CarbonImmutable::parse($f['until'])->endOfDay();
        }

        return [
            'from' => $from, 'until' => $until, 'months' => Metrics::monthsBetween($from, $until),
            'currency' => (string) ($f['currency'] ?? 'AUD'),
            'metrics' => app(Metrics::class)->including((bool) ($f['demo'] ?? false)),
        ];
    }
}
