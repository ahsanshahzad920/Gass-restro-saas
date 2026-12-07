<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Enums\ReservationStatus;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\Reservation;
use App\Models\WaitlistEntry;
use App\Support\Branches\LocalTime;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

/** Bookings, covers, no-shows and waits for a date range. */
class ReservationAnalytics extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-chart-no-axes-column';

    protected static string|UnitEnum|null $navigationGroup = 'Today';

    protected static ?int $navigationSort = 80;

    protected static ?string $slug = 'reservation-analytics';

    protected string $view = 'filament.restaurant.reservation-analytics';

    #[Url]
    public ?int $branch = null;

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $until = null;

    public static function getNavigationLabel(): string
    {
        return __('Reservation analytics');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('reservations') && (auth()->user()?->can('reservations.analytics') ?? false);
    }

    public function mount(): void
    {
        $this->from ??= now()->subDays(29)->toDateString();
        $this->until ??= now()->toDateString();
    }

    /** @return Builder<Reservation> */
    private function query(): Builder
    {
        return Reservation::query()->whereDate('starts_at', '>=', (string) $this->from)->whereDate('starts_at', '<=', (string) $this->until)
            ->when($this->branch, fn (Builder $q) => $q->where('branch_id', $this->branch));
    }

    /** @return array<string, mixed> */
    public function stats(): array
    {
        $all = $this->query()->get(['id', 'status', 'party_size', 'starts_at']);
        $finished = $all->whereIn('status', [ReservationStatus::Completed, ReservationStatus::Seated]);
        $noShows = $all->where('status', ReservationStatus::NoShow)->count();
        $due = $all->whereIn('status', [ReservationStatus::Completed, ReservationStatus::Seated, ReservationStatus::NoShow])->count();
        $waits = WaitlistEntry::query()->whereNotNull('seated_at')->whereDate('created_at', '>=', (string) $this->from)->whereDate('created_at', '<=', (string) $this->until)
            ->when($this->branch, fn (Builder $q) => $q->where('branch_id', $this->branch))->get(['created_at', 'seated_at']);

        $byDay = $all->groupBy(fn ($r) => LocalTime::of($r->starts_at)?->format('Y-m-d'))->sortKeys()
            ->map(fn ($rows, $day) => ['day' => $day, 'bookings' => $rows->count(), 'covers' => (int) $rows->whereNotIn('status', [ReservationStatus::Canceled, ReservationStatus::NoShow])->sum('party_size')])->values();

        return [
            'bookings' => $all->count(),
            'covers' => (int) $finished->sum('party_size'),
            'average_party' => $all->count() > 0 ? round((float) $all->avg('party_size'), 1) : 0,
            'no_show_rate' => $due > 0 ? round($noShows / $due * 100) : 0,
            'cancelled' => $all->where('status', ReservationStatus::Canceled)->count(),
            'average_wait' => $waits->count() > 0 ? (int) round($waits->avg(fn ($w) => $w->created_at->diffInMinutes($w->seated_at))) : null,
            'by_day' => $byDay->all(),
            'by_status' => collect(ReservationStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $all->where('status', $s)->count()])->all(),
        ];
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return Branch::query()->orderBy('name')->pluck('name', 'id')->all();
    }
}
