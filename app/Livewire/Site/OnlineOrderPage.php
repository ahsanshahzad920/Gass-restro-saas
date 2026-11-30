<?php

declare(strict_types=1);

namespace App\Livewire\Site;

use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The online menu. From a table QR code it knows the table and its branch. */
#[Layout('components.layouts.site')]
class OnlineOrderPage extends Component
{
    #[Url]
    public ?string $table = null;

    public function diningTable(): ?DiningTable
    {
        return $this->table === null ? null : DiningTable::query()->with('branch')->where('qr_token', $this->table)->where('is_active', true)->first();
    }

    public function branch(): Branch
    {
        return $this->diningTable()->branch ?? Branch::query()->where('is_default', true)->firstOrFail();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function sections(): Collection
    {
        $branch = $this->branch();
        $categories = Menu::openAt($branch, 'online')->flatMap(fn (Menu $m) => $m->categories)->unique('id')->where('is_active', true);
        $items = MenuItem::query()->with(['media', 'addonGroups.addons', 'variations'])
            ->whereIn('menu_category_id', $categories->pluck('id'))->where('is_active', true)
            ->where(fn ($q) => $q->doesntHave('branches')->orWhereHas('branches', fn ($b) => $b->whereKey($branch->id)))
            ->orderBy('sort')->get()->groupBy('menu_category_id');

        return $categories->map(fn ($c) => ['category' => $c, 'items' => $items->get($c->id, collect())])->filter(fn ($s) => $s['items']->isNotEmpty())->values();
    }

    public function render(): View
    {
        return view('livewire.site.online-order-page', ['sections' => $this->sections(), 'diningTable' => $this->diningTable()]);
    }
}
