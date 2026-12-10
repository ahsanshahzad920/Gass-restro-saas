<?php

declare(strict_types=1);

use App\Filament\Restaurant\Pages\AiAssistantSettings;
use App\Models\Integration;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Tenant;
use App\Support\Ai\TenantAi;
use App\Support\Assistant\Llm\AnthropicProvider;
use App\Support\Assistant\Llm\FakeProvider;
use App\Support\Website\AiConciergeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function storeKey(Tenant $tenant, string $key, string $model = 'claude-haiku-5-5', bool $enabled = true): void
{
    $tenant->run(fn () => app(TenantAi::class)->store($key, $model, $enabled, $tenant->owner));
}

it('stores the Anthropic key encrypted, never as plaintext', function () {
    $tenant = restaurant();
    storeKey($tenant, 'sk-ant-secret-ABCDEF123456');

    $raw = (string) DB::table('integrations')->where('tenant_id', $tenant->id)->where('provider', 'anthropic')->value('config');
    expect($raw)->not->toBe('')->and($raw)->not->toContain('sk-ant-secret-ABCDEF123456');

    $tenant->run(fn () => expect(Integration::query()->where('provider', 'anthropic')->first()->config['api_key'])->toBe('sk-ant-secret-ABCDEF123456'));
});

it('resolves Anthropic only with an enabled, valid key; otherwise the fake provider', function () {
    $tenant = restaurant();

    $tenant->run(function () {
        expect(app(TenantAi::class)->source())->toBe('fake')
            ->and(app(TenantAi::class)->provider())->toBeInstanceOf(FakeProvider::class);
    });

    storeKey($tenant, 'sk-ant-valid-000000000000', enabled: true);
    $tenant->run(function () {
        expect(app(TenantAi::class)->source())->toBe('anthropic')
            ->and(app(TenantAi::class)->provider())->toBeInstanceOf(AnthropicProvider::class);
    });

    storeKey($tenant, 'sk-ant-valid-000000000000', enabled: false);
    $tenant->run(fn () => expect(app(TenantAi::class)->source())->toBe('fake'));
});

it('uses the platform key only when the platform setting allows it', function () {
    $tenant = restaurant();
    config(['services.anthropic.key' => 'sk-ant-platform-000000000000']);

    config(['assistant.allow_platform_key' => false]);
    $tenant->run(fn () => expect(app(TenantAi::class)->credentials())->toBeNull());

    config(['assistant.allow_platform_key' => true]);
    $tenant->run(fn () => expect(app(TenantAi::class)->credentials()['key'])->toBe('sk-ant-platform-000000000000'));
});

it('never uses one restaurant\'s key for another', function () {
    $a = restaurant('saffron-table');
    $b = restaurant('harbour-noodles');
    storeKey($a, 'sk-ant-A-key-1111111111');

    $a->run(fn () => expect(app(TenantAi::class)->credentials()['key'])->toBe('sk-ant-A-key-1111111111'));
    $b->run(fn () => expect(app(TenantAi::class)->credentials())->toBeNull());
});

it('calls Anthropic with the tenant\'s own key and never returns it', function () {
    $tenant = restaurant();
    storeKey($tenant, 'sk-ant-conc-2222222222');
    Http::fake(['api.anthropic.com/*' => Http::response([
        'stop_reason' => 'end_turn',
        'content' => [['type' => 'text', 'text' => json_encode(['message' => 'Try the wings', 'item_ids' => []])]],
    ])]);

    $result = $tenant->run(function () {
        $category = MenuCategory::query()->create(['name' => ['en' => 'Bar'], 'is_active' => true]);
        MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Wings'], 'price_minor' => 1200, 'is_active' => true]);

        return app(AiConciergeService::class)->ask('something tasty');
    });

    expect($result['source'])->toBe('anthropic');
    expect(json_encode($result))->not->toContain('sk-ant-');
    Http::assertSent(fn ($request) => $request->url() === 'https://api.anthropic.com/v1/messages'
        && $request->hasHeader('x-api-key', 'sk-ant-conc-2222222222'));
});

it('handles Test connection errors without storing anything', function () {
    $tenant = restaurant();

    $tenant->run(function () {
        $ai = app(TenantAi::class);

        // Bad format is rejected before any request (no sequence item consumed).
        expect($ai->test('not-a-key', 'claude-haiku-5-5')['ok'])->toBeFalse();

        Http::fakeSequence('api.anthropic.com/*')->pushStatus(401)->pushStatus(429)->push(['ok' => true], 200);

        expect($ai->test('sk-ant-bad-333333333333', 'claude-haiku-5-5')['ok'])->toBeFalse();
        expect($ai->test('sk-ant-rl-444444444444', 'claude-haiku-5-5'))->toMatchArray(['ok' => false]);
        expect($ai->test('sk-ant-good-555555555555', 'claude-haiku-5-5')['ok'])->toBeTrue();

        expect($ai->hasKey())->toBeFalse();
    });
});

it('never pre-fills or renders the saved key in the settings page', function () {
    $tenant = restaurant();
    storeKey($tenant, 'sk-ant-page-6666666666');
    inPanel($tenant);

    Livewire::test(AiAssistantSettings::class)
        ->assertSet('apiKey', null)
        ->assertSee('6666')
        ->assertDontSee('sk-ant-page-6666666666');
});

it('records an audit entry for saving and removing, without the key', function () {
    $tenant = restaurant();
    storeKey($tenant, 'sk-ant-audit-7777777777');
    $tenant->run(fn () => app(TenantAi::class)->remove($tenant->owner));

    $events = DB::table('activity_log')->whereIn('event', ['ai.key.saved', 'ai.key.removed'])->get();
    expect($events)->toHaveCount(2);
    foreach ($events as $entry) {
        expect((string) $entry->properties)->not->toContain('sk-ant-audit-7777777777');
    }
});
