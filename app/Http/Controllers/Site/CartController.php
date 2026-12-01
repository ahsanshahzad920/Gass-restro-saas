<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Models\MenuItem;
use App\Support\Money\MoneyFormat;
use App\Support\Website\Catalog;
use App\Support\Website\SiteCart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Website "Add to cart": one tap, build-your-own, concierge cards, "make it a meal" and reorder.
 * JSON for the scripts, a redirect for browsers without JavaScript. Prices come from the catalog.
 */
final class CartController
{
    public function __construct(private readonly SiteCart $cart) {}

    public function add(Request $request, Catalog $catalog): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'item' => ['required', 'integer'],
            'variation' => ['nullable', 'integer'],
            'addons' => ['array', 'max:20'],
            'addons.*' => ['integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);
        $item = MenuItem::query()->with(['addonGroups.addons', 'variations', 'menuCategory'])->where('is_active', true)->findOrFail($data['item']);

        // Required choices and no choices sent: the order page opens the item's options.
        if ($this->cart->needsChoice($item) && empty($data['addons']) && empty($data['variation'])) {
            return $request->wantsJson() ? response()->json(['choose' => $catalog->addUrl($item)], 409) : redirect($catalog->addUrl($item));
        }

        $index = $this->cart->add($item, $data['variation'] ?? null, $data['addons'] ?? [], (int) ($data['quantity'] ?? 1));
        $upsell = $item->addonGroups->first(fn ($g) => $g->min_select === 0 && str_contains(mb_strtolower((string) $g->getTranslation('name', 'en', false)), 'meal'))
            ?->addons->where('is_active', true)->first();

        return $request->wantsJson()
            ? response()->json($this->summary() + ['line' => $index, 'added' => $item->name, 'upsell' => $upsell ? ['addon' => $upsell->id, 'name' => $upsell->name, 'price' => MoneyFormat::for(tenant())->format((int) $upsell->price_minor)] : null])
            : back()->with('cart_added', __(':item is in your cart.', ['item' => $item->name]));
    }

    public function addon(Request $request, int $line): JsonResponse|RedirectResponse
    {
        $this->cart->addAddon($line, (int) $request->validate(['addon' => ['required', 'integer']])['addon']);

        return $request->wantsJson() ? response()->json($this->summary()) : back();
    }

    /** "Order your usual again": the items of the last order on this device, at today's prices. */
    public function reorder(Request $request): JsonResponse|RedirectResponse
    {
        $usual = json_decode((string) $request->cookie('site_usual'), true);
        foreach (is_array($usual) ? array_slice($usual, 0, 10) : [] as $row) {
            $item = MenuItem::query()->with(['addonGroups.addons', 'variations'])->where('is_active', true)->find((int) ($row[0] ?? 0));
            if ($item !== null && ! $this->cart->needsChoice($item)) {
                $this->cart->add($item, null, [], max(1, min(20, (int) ($row[1] ?? 1))));
            }
        }

        return $request->wantsJson() ? response()->json($this->summary()) : redirect()->route('tenant.site.menu');
    }

    /** Stepper on the website cards: set an item's quantity (0 removes it). */
    public function set(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['item' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'min:0', 'max:99']]);
        $item = MenuItem::query()->with(['addonGroups.addons', 'variations'])->where('is_active', true)->findOrFail($data['item']);
        if ($this->cart->needsChoice($item)) {
            // Customised dishes only go down here; adding one more opens the item modal.
            abort_unless((int) $data['quantity'] < ($this->cart->quantities()[$item->id] ?? 0), 409);
            $this->cart->decrement($item);
        } else {
            $this->cart->setQuantity($item, (int) $data['quantity']);
        }

        return $request->wantsJson() ? response()->json($this->summary()) : back();
    }

    /** @return array{count: int, total: int, total_label: string, qty: object} */
    private function summary(): array
    {
        return ['count' => $this->cart->count(), 'total' => $this->cart->total(), 'total_label' => MoneyFormat::for(tenant())->format($this->cart->total()), 'qty' => (object) $this->cart->quantities()];
    }
}
