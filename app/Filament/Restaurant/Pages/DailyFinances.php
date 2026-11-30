<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\DayClose;
use App\Support\Branches\BusinessDay;
use App\Support\Orders\DailyFinance;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/** One branch, one business day: what was sold and taken, and the end-of-day cash count. */
class DailyFinances extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-calculator';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'daily-finances';

    protected string $view = 'filament.restaurant.daily-finances';

    #[Url]
    public ?int $branch = null;

    #[Url]
    public ?string $date = null;

    public static function getNavigationLabel(): string
    {
        return __('Daily finances');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('orders') && (auth()->user()?->can('finance.view') ?? false);
    }

    public function mount(): void
    {
        $branch = Branch::query()->where('is_default', true)->first() ?? Branch::query()->firstOrFail();
        $this->branch ??= $branch->id;
        $this->date ??= BusinessDay::of($branch)->toDateString();
    }

    public function branchModel(): Branch
    {
        return Branch::query()->findOrFail($this->branch);
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return Branch::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        return DailyFinance::for($this->branchModel(), (string) $this->date);
    }

    public function closed(): ?DayClose
    {
        return DayClose::query()->with('closedBy')->where('branch_id', $this->branch)->whereDate('business_date', (string) $this->date)->first();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('close')->label(__('Close the day'))->icon('lucide-lock')
                ->visible(fn (): bool => (auth()->user()?->can('finance.close') ?? false) && $this->closed() === null)
                ->schema([
                    Money::field('counted', 'Cash counted in the drawers')->required(),
                    Textarea::make('notes')->label(__('Notes'))->rows(2)->maxLength(500),
                ])
                ->action(function (array $data): void {
                    if ($this->closed() !== null) {
                        throw ValidationException::withMessages(['counted' => __('This day is already closed.')]);
                    }

                    $summary = $this->summary();
                    DayClose::query()->create([
                        'branch_id' => $this->branch, 'business_date' => $this->date, 'totals' => $summary,
                        'expected_cash_minor' => $summary['expected_cash'], 'counted_cash_minor' => (int) $data['counted'],
                        'notes' => $data['notes'] ?? null, 'closed_by_id' => auth()->id(), 'closed_at' => now(),
                    ]);
                    activity('finance')->causedBy(auth()->user())->event('day.closed')->withProperties(['branch' => $this->branch, 'date' => $this->date, 'variance' => (int) $data['counted'] - $summary['expected_cash']])->log('Day closed');
                    Notification::make()->success()->title(__('Day closed'))->send();
                }),
        ];
    }
}
