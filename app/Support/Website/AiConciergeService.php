<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Models\MenuItem;
use App\Support\Ai\TenantAi;
use App\Support\Money\MoneyFormat;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * "What should I eat?": asks Claude (Messages API) to pick dishes from this restaurant's live menu,
 * then keeps only ids that are really on the menu and in stock. Without an API key, or when the
 * call fails or takes longer than 8 seconds, simple rules on tags and price answer instead.
 */
final readonly class AiConciergeService
{
    public function __construct(private Catalog $catalog, private TenantAi $ai) {}

    /** @return array{message: string, items: list<array<string, mixed>>, source: string} */
    public function ask(string $question): array
    {
        $available = $this->available();
        $answer = $this->claude($question, $available) ?? $this->rules($question, $available);

        return ['message' => $answer['message'], 'items' => $this->cards($available->only($answer['ids'])->take(4)), 'source' => $answer['source']];
    }

    /** @return Collection<int, MenuItem> */
    private function available(): Collection
    {
        return $this->catalog->items()->reject(fn (MenuItem $i): bool => (bool) $i->sold_out_until?->isFuture())->keyBy('id');
    }

    /**
     * @param  Collection<int, MenuItem>  $menu
     * @return array{message: string, ids: list<int>, source: string}|null
     */
    private function claude(string $question, Collection $menu): ?array
    {
        $credentials = $this->ai->credentials();
        if ($credentials === null || $menu->isEmpty()) {
            return null;
        }
        $key = $credentials['key'];
        $model = $credentials['model'];

        // The menu prompt is stable for 10 minutes, so it is also cached by the API between guests.
        $system = Cache::remember('concierge-menu:'.tenant()?->getTenantKey(), 600, fn (): string => $this->systemPrompt($menu));

        try {
            $response = Http::timeout(8)->withHeaders([
                'x-api-key' => $key,
                'anthropic-version' => '2023-06-01',
            ])->post('https://api.anthropic.com/v1/messages', [
                'model' => $model,
                'max_tokens' => 400,
                'output_config' => [
                    'effort' => 'low',
                    'format' => ['type' => 'json_schema', 'schema' => [
                        'type' => 'object',
                        'properties' => ['message' => ['type' => 'string'], 'item_ids' => ['type' => 'array', 'items' => ['type' => 'integer']]],
                        'required' => ['message', 'item_ids'],
                        'additionalProperties' => false,
                    ]],
                ],
                'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
                'messages' => [['role' => 'user', 'content' => mb_substr($question, 0, 300)]],
            ])->throw()->json();

            if (($response['stop_reason'] ?? null) === 'refusal') {
                return null;
            }
            $text = '';
            foreach ((array) ($response['content'] ?? []) as $block) {
                if (is_array($block) && ($block['type'] ?? null) === 'text') {
                    $text = (string) ($block['text'] ?? '');
                    break;
                }
            }
            $json = json_decode((string) $text, true);
            if (! is_array($json) || ! is_string($json['message'] ?? null)) {
                return null;
            }
            $ids = array_values(array_filter(array_map(intval(...), (array) ($json['item_ids'] ?? [])), fn (int $id): bool => $menu->has($id)));

            return ['message' => mb_substr($json['message'], 0, 400), 'ids' => $ids, 'source' => 'anthropic'];
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @param Collection<int, MenuItem> $menu */
    private function systemPrompt(Collection $menu): string
    {
        $money = MoneyFormat::for(tenant());
        $lines = $menu->map(fn (MenuItem $i): string => json_encode([
            'id' => $i->id, 'name' => $i->name, 'price' => $money->format($i->price_minor), 'category' => $i->menuCategory?->name,
            'tags' => $this->tags($i), 'about' => mb_substr((string) $i->description, 0, 120),
        ], JSON_UNESCAPED_UNICODE))->implode("\n");

        return 'You are the friendly menu helper for '.tenant()?->name.'. Recommend 1 to 4 dishes from this menu only, '
            .'matching what the guest asks (diet, spice, budget, group size). Never invent dishes, prices or allergen facts; '
            .'if the guest has an allergy, remind them to tell the staff. Reply with a short, warm message (max 2 sentences) '
            ."and the ids of the dishes you recommend.\n\nMenu (one JSON object per line):\n".$lines;
    }

    /** @return list<string> */
    public function tags(MenuItem $item): array
    {
        $tags = $item->dietaryTags->pluck('key')->all();
        if ($item->is_veg === true) {
            $tags[] = 'vegetarian';
        }
        if ($item->is_halal) {
            $tags[] = 'halal';
        }
        if ($item->spice_level > 0) {
            $tags[] = 'spicy-'.$item->spice_level;
        }
        $item->loadMissing('allergens');
        foreach ($item->allergens as $allergen) {
            $tags[] = 'contains-'.$allergen->key;
        }

        return array_values(array_unique($tags));
    }

    /**
     * @param  Collection<int, MenuItem>  $menu
     * @return array{message: string, ids: list<int>, source: string}
     */
    private function rules(string $question, Collection $menu): array
    {
        $q = mb_strtolower($question);
        $picked = $menu;
        $said = [];

        if (str_contains($q, 'spic') || str_contains($q, 'hot')) {
            $picked = $picked->filter(fn (MenuItem $i): bool => $i->spice_level >= 2);
            $said[] = __('spicy');
        }
        if (str_contains($q, 'vegan')) {
            $picked = $picked->filter(fn (MenuItem $i): bool => in_array('vegan', $this->tags($i), true));
            $said[] = __('vegan');
        } elseif (str_contains($q, 'veg')) {
            $picked = $picked->filter(fn (MenuItem $i): bool => (bool) array_intersect(['vegetarian', 'vegan'], $this->tags($i)));
            $said[] = __('vegetarian');
        }
        if (preg_match('/under\s*\D?(\d+)/', $q, $m) === 1) {
            $limit = (int) $m[1] * 100;
            $picked = $picked->filter(fn (MenuItem $i): bool => $i->price_minor <= $limit);
            $said[] = __('under :n', ['n' => $m[1]]);
        }
        if (str_contains($q, 'for 2') || str_contains($q, 'two') || str_contains($q, 'share')) {
            $sharing = $picked->filter(fn (MenuItem $i): bool => (int) $i->serves >= 2);
            $picked = $sharing->isNotEmpty() ? $sharing : $picked;
            $said[] = __('to share');
        }

        $ids = (str_contains($q, 'surprise') ? $picked->shuffle() : $picked->sortByDesc('is_featured'))->take(3)->keys()->all();

        return [
            'message' => $ids === [] ? __('Nothing matches exactly, but these are our favourites.') : ($said === [] ? __('Here are a few dishes our guests love.') : __('Good choice! Here is what I would pick: :what.', ['what' => implode(', ', $said)])),
            'ids' => $ids === [] ? $menu->sortByDesc('is_featured')->take(3)->keys()->all() : $ids,
            'source' => 'rules',
        ];
    }

    /**
     * @param  Collection<int, MenuItem>  $items
     * @return list<array<string, mixed>>
     */
    private function cards(Collection $items): array
    {
        $money = MoneyFormat::for(tenant());

        return $items->map(fn (MenuItem $i): array => [
            'id' => $i->id, 'name' => $i->name, 'price' => $money->format($i->price_minor), 'image' => $i->photoUrl(),
            'about' => mb_substr((string) $i->description, 0, 90), 'choose' => app(SiteCart::class)->needsChoice($i) ? $this->catalog->addUrl($i) : null,
        ])->values()->all();
    }
}
