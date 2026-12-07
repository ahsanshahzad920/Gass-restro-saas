<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Models\MenuItem;
use Illuminate\Validation\ValidationException;

/**
 * The online order cart, kept in the session so the website (one-tap add, build-your-own, upsell,
 * concierge, reorder) and the existing order page share it. Prices are always worked out here,
 * on the server, from the catalog; the browser only sends ids.
 *
 * Line shape (same as the order page): item, name, variation, addons (addon id => 1), quantity, unit.
 */
final class SiteCart
{
    private const string KEY = 'site.cart';

    /** @return list<array{item: int, name: string, variation: int|null, addons: array<int, int>, quantity: int, unit: int}> */
    public function lines(): array
    {
        return array_values((array) session(self::KEY, []));
    }

    /** @param list<array<string, mixed>> $lines */
    public function put(array $lines): void
    {
        session([self::KEY => $lines, 'site.cart_count' => (int) array_sum(array_column($lines, 'quantity'))]);
    }

    public function count(): int
    {
        return (int) array_sum(array_column($this->lines(), 'quantity'));
    }

    public function total(): int
    {
        return (int) array_sum(array_map(fn (array $l): int => (int) $l['unit'] * (int) $l['quantity'], $this->lines()));
    }

    /** True when the item cannot go in without choosing options (the modal is needed). */
    public function needsChoice(MenuItem $item): bool
    {
        return $item->variations->where('is_active', true)->isNotEmpty() || $item->addonGroups->contains(fn ($g) => $g->min_select > 0 && ! self::isIncludes($g));
    }

    /**
     * @param  list<int>  $addonIds
     * @return int index of the line
     */
    public function add(MenuItem $item, ?int $variationId = null, array $addonIds = [], int $quantity = 1): int
    {
        abort_unless($item->is_active && ! $item->sold_out_until?->isFuture(), 422, __('This item is not available right now.'));
        $item->loadMissing(['addonGroups.addons', 'variations']);

        $variation = $variationId !== null ? $item->variations->where('is_active', true)->firstWhere('id', $variationId) : null;
        if ($variationId !== null && $variation === null) {
            throw ValidationException::withMessages(['variation' => __('Choose one of the sizes.')]);
        }

        $addons = array_fill_keys(array_values(array_unique(array_map(intval(...), $addonIds))), 1);
        $known = $item->addonGroups->flatMap->addons->where('is_active', true)->keyBy('id');
        foreach ($item->addonGroups as $group) {
            $count = count(array_intersect_key($addons, array_flip($group->addons->modelKeys())));
            if ($count < $group->min_select || $count > $group->max_select) {
                throw ValidationException::withMessages(['addons' => __('Choose :min to :max for :group.', ['min' => $group->min_select, 'max' => $group->max_select, 'group' => $group->name])]);
            }
        }
        if (array_diff_key($addons, $known->all()) !== []) {
            throw ValidationException::withMessages(['addons' => __('That option is not available.')]);
        }

        $unit = ($variation !== null ? (int) $variation->price_minor : $item->price_minor) + (int) $known->only(array_keys($addons))->sum('price_minor');
        $lines = $this->lines();

        // The same item with the same choices just goes up in quantity.
        foreach ($lines as $i => $line) {
            if ($line['item'] === $item->id && $line['variation'] === $variation?->id && $line['addons'] == $addons) {
                $lines[$i]['quantity'] = min(99, $line['quantity'] + $quantity);
                $this->put($lines);

                return $i;
            }
        }

        $lines[] = ['item' => $item->id, 'name' => $item->name, 'variation' => $variation?->id, 'addons' => $addons, 'quantity' => max(1, min(99, $quantity)), 'unit' => $unit];
        $this->put($lines);

        return count($lines) - 1;
    }

    /** "Make it a meal": add an optional add-on to a line already in the cart. */
    public function addAddon(int $index, int $addonId): void
    {
        $lines = $this->lines();
        $line = $lines[$index] ?? abort(404);
        $item = MenuItem::query()->with(['addonGroups.addons', 'variations'])->findOrFail($line['item']);
        $addon = $item->addonGroups->flatMap->addons->where('is_active', true)->firstWhere('id', $addonId) ?? abort(404);

        if (! isset($line['addons'][$addon->id])) {
            $lines[$index]['addons'][$addon->id] = 1;
            $lines[$index]['unit'] += (int) $addon->price_minor;
            $this->put($lines);
        }
    }

    /**
     * Quantity per item across all its lines, customised or not (what the card steppers show).
     *
     * @return array<int, int>
     */
    public function quantities(): array
    {
        $qty = [];
        foreach ($this->lines() as $line) {
            $qty[$line['item']] = ($qty[$line['item']] ?? 0) + (int) $line['quantity'];
        }

        return $qty;
    }

    /** Stepper "−" on a customised dish: one fewer of its most recent line. */
    public function decrement(MenuItem $item): void
    {
        $lines = $this->lines();
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if ($lines[$i]['item'] === $item->id) {
                if ($lines[$i]['quantity'] > 1) {
                    $lines[$i]['quantity']--;
                } else {
                    unset($lines[$i]);
                }
                $this->put(array_values($lines));

                return;
            }
        }
    }

    /** Stepper: set the quantity of an item's plain line (0 removes it). */
    public function setQuantity(MenuItem $item, int $quantity): void
    {
        $quantity = max(0, min(99, $quantity));
        $lines = $this->lines();
        foreach ($lines as $i => $line) {
            if ($line['item'] === $item->id && $line['addons'] === [] && $line['variation'] === null) {
                if ($quantity === 0) {
                    unset($lines[$i]);
                } else {
                    $lines[$i]['quantity'] = $quantity;
                }
                $this->put(array_values($lines));

                return;
            }
        }
        if ($quantity > 0) {
            $this->add($item, null, [], $quantity);
        }
    }

    /** A group named "Includes…" lists what a set meal contains; it is shown, never chosen. */
    public static function isIncludes(object $group): bool
    {
        return str_starts_with(mb_strtolower((string) $group->getTranslation('name', 'en', false)), 'includes');
    }

    public function clear(): void
    {
        $this->put([]);
    }

    /**
     * Each line's chosen size and options in small text, e.g. "Large · Extra cheese".
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<int, string>
     */
    public function details(array $lines): array
    {
        $items = MenuItem::query()->with(['variations', 'addonGroups.addons'])->whereIn('id', array_column($lines, 'item'))->get()->keyBy('id');

        return array_map(function (array $l) use ($items): string {
            $item = $items->get($l['item']);
            if ($item === null) {
                return '';
            }
            $parts = $l['variation'] ? [(string) $item->variations->firstWhere('id', $l['variation'])?->name] : [];
            foreach ($item->addonGroups->flatMap->addons->whereIn('id', array_keys((array) $l['addons'])) as $addon) {
                $parts[] = (string) $addon->name;
            }

            return implode(' · ', array_filter($parts));
        }, $lines);
    }
}
