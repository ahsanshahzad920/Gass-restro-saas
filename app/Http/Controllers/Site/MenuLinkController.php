<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Models\MenuCategory;
use App\Models\MenuItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Short and old menu links: /item/{slug} and the old /order page. */
final class MenuLinkController
{
    /** An item's link opens the menu with that item's options sheet. */
    public function item(string $slug): RedirectResponse
    {
        $item = MenuItem::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();

        // Temporary until the item page exists: never indexed, never in the sitemap.
        return redirect()->route('tenant.site.menu', ['add' => $item->id])->header('X-Robots-Tag', 'noindex');
    }

    /** /order?cat=5&table=… → /menu/{category}?table=… (permanent). */
    public function order(Request $request): RedirectResponse
    {
        $query = array_filter($request->only(['table', 'add', 'q']), fn ($v): bool => is_string($v) && $v !== '');
        $category = $request->integer('cat') > 0 ? MenuCategory::query()->whereKey($request->integer('cat'))->value('slug') : null;

        return redirect($category !== null ? route('tenant.online-menu', ['slug' => $category, ...$query]) : route('tenant.site.menu', $query), 301);
    }
}
