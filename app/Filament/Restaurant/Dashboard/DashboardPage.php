<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Dashboard;

use App\Filament\Restaurant\Concerns\Money;
use App\Models\DashboardLayout;
use App\Support\Branches\BranchAccess;
use App\Support\Dashboard\DashboardFilters;
use App\Support\Dashboard\Widget;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/**
 * A customisable dashboard: date presets in business days, a branch or all branches,
 * widgets each person can show, hide and reorder (saved per person per restaurant).
 * The Hub, inventory overview and gift card analytics are dashboards.
 */
abstract class DashboardPage extends Page
{
    protected string $view = 'filament.restaurant.dashboard';

    #[Url]
    public string $preset = 'today';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $until = null;

    /** "all" or a branch id. */
    #[Url]
    public string $branch = 'all';

    public bool $editing = false;

    /** Key of this dashboard, used for saved layouts. */
    abstract public static function dashboardKey(): string;

    /** @return list<Widget> */
    abstract public static function widgets(): array;

    public function getHeading(): string
    {
        return '';
    }

    /** @return list<Widget> */
    public function available(): array
    {
        return array_values(array_filter(static::widgets(), fn (Widget $w): bool => $w->available()));
    }

    /** @return list<array{key: string, visible: bool}> */
    public function layout(): array
    {
        $known = collect($this->available())->keyBy('key');
        $saved = DashboardLayout::query()->where('user_id', auth()->id())->where('dashboard', static::dashboardKey())->value('widgets');
        $layout = collect(is_array($saved) ? $saved : [])->filter(fn ($w) => isset($w['key']) && $known->has($w['key']))->values();

        // Widgets added since the layout was saved go to the end, hidden.
        foreach ($known as $key => $widget) {
            if (! $layout->contains('key', $key)) {
                $layout->push(['key' => $key, 'visible' => $saved === null && $widget->default]);
            }
        }

        return $layout->map(fn ($w) => ['key' => (string) $w['key'], 'visible' => (bool) $w['visible']])->all();
    }

    /** @param list<array<string, mixed>> $widgets */
    private function store(array $widgets): void
    {
        $known = collect($this->available())->pluck('key')->all();
        $clean = array_values(array_filter(array_map(fn ($w) => ['key' => (string) ($w['key'] ?? ''), 'visible' => (bool) ($w['visible'] ?? false)], $widgets), fn ($w) => in_array($w['key'], $known, true)));

        DashboardLayout::query()->updateOrCreate(['user_id' => auth()->id(), 'dashboard' => static::dashboardKey()], ['widgets' => $clean]);
    }

    /** @param list<string> $keys New order from drag and drop. */
    public function reorder(array $keys): void
    {
        $layout = collect($this->layout())->keyBy('key');
        $ordered = array_values(array_filter(array_map(fn ($k) => $layout[$k] ?? null, $keys)));

        $this->store([...$ordered, ...$layout->except($keys)->values()->all()]);
    }

    public function toggle(string $key): void
    {
        $this->store(array_map(fn ($w) => $w['key'] === $key ? ['key' => $key, 'visible' => ! $w['visible']] : $w, $this->layout()));
    }

    public function resetLayout(): void
    {
        DashboardLayout::query()->where('user_id', auth()->id())->where('dashboard', static::dashboardKey())->delete();
    }

    public function filters(): DashboardFilters
    {
        $allowed = app(BranchAccess::class)->for(auth()->user())->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $branches = $this->branch === 'all' ? $allowed : array_values(array_intersect($allowed, [(int) $this->branch]));

        return DashboardFilters::make($this->preset, $this->from, $this->until, array_map(intval(...), $branches));
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return app(BranchAccess::class)->for(auth()->user())->pluck('name', 'id')->all();
    }

    /** @return list<array{widget: Widget, data: array<string, mixed>}> */
    public function visibleWidgets(): array
    {
        $filters = $this->filters();
        $byKey = collect($this->available())->keyBy('key');

        return collect($this->layout())->where('visible', true)
            ->map(fn ($w) => ['widget' => $byKey[$w['key']], 'data' => $byKey[$w['key']]->resolve($filters)])
            ->values()->all();
    }

    /** @return list<array{key: string, label: string, visible: bool}> */
    public function catalogue(): array
    {
        $byKey = collect($this->available())->keyBy('key');

        return array_map(fn ($w) => ['key' => $w['key'], 'label' => $byKey[$w['key']]->label, 'visible' => $w['visible']], $this->layout());
    }

    public function format(string $format, int|float|null $value): string
    {
        return match ($format) {
            'money' => Money::format((int) $value),
            'percent' => round((float) $value, 1).'%',
            default => number_format((float) $value, is_float($value) && floor($value) !== $value ? 1 : 0),
        };
    }

    public static function delta(int|float $value, int|float|null $previous): ?int
    {
        if ($previous === null || (float) $previous === 0.0) {
            return null;
        }

        return (int) round(($value - $previous) / abs((float) $previous) * 100);
    }
}
