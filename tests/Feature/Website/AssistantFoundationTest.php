<?php

declare(strict_types=1);

use App\Enums\UsageMetric;
use App\Models\AiConversation;
use App\Models\AiEvent;
use App\Models\AiMessage;
use App\Models\Plan;
use App\Models\Tenant;
use App\Support\Assistant\Llm\FakeProvider;
use App\Support\Assistant\Llm\LlmException;
use App\Support\Assistant\Llm\LlmProvider;
use App\Support\Assistant\PromptBuilder;
use App\Support\Assistant\Tools\AssistantTool;
use App\Support\Assistant\Tools\ToolContext;
use App\Support\Assistant\Tools\ToolRegistry;
use App\Support\Tenancy\TenantPlan;

/** A tool that reports which restaurant and conversation the server gave it. */
final class EchoContextTool implements AssistantTool
{
    public function name(): string
    {
        return 'echo_context';
    }

    public function description(): string
    {
        return 'Test tool.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['word' => ['type' => 'string']], 'required' => ['word'], 'additionalProperties' => false];
    }

    public function rules(): array
    {
        return ['word' => ['required', 'string', 'max:10']];
    }

    public function run(array $input, ToolContext $context): array
    {
        return ['word' => $input['word'], 'tenant' => $context->tenant->slug, 'conversation' => $context->conversation->ulid];
    }
}

function fakeLlm(): FakeProvider
{
    $fake = new FakeProvider;
    app()->instance(LlmProvider::class, $fake);

    return $fake;
}

function assistantRestaurant(string $slug = 'saffron-table'): Tenant
{
    $tenant = restaurant($slug);
    app(TenantPlan::class)->forget();
    withAllModules($tenant);
    app(TenantPlan::class)->forget();

    return $tenant;
}

it('is hidden when the restaurant does not have the assistant module', function () {
    $tenant = restaurant();
    fakeLlm();

    $this->getJson(site($tenant, 'site/assistant'))->assertNotFound();
    $this->postJson(site($tenant, 'site/assistant/messages'), ['message' => 'hi'])->assertNotFound();
});

it('starts a conversation, stores it for this restaurant and replays it', function () {
    $tenant = assistantRestaurant();
    $fake = fakeLlm()->push(FakeProvider::text('Hello! What would you like?'));

    $this->getJson(site($tenant, 'site/assistant'))->assertOk()->assertJson(['conversation' => null, 'messages' => []])->assertJsonStructure(['csrf_token']);

    $reply = $this->postJson(site($tenant, 'site/assistant/messages'), ['message' => 'I want a burger'])
        ->assertOk()->assertJson(['reply' => 'Hello! What would you like?', 'failed' => false]);

    $this->getJson(site($tenant, 'site/assistant'))->assertOk()
        ->assertJson(['conversation' => $reply->json('conversation'), 'messages' => [['role' => 'user', 'text' => 'I want a burger'], ['role' => 'assistant', 'text' => 'Hello! What would you like?']]]);

    $tenant->run(function () {
        expect(AiConversation::query()->count())->toBe(1)
            ->and(AiMessage::query()->count())->toBe(2)
            ->and(AiEvent::query()->where('type', 'message')->count())->toBe(1);
    });

    // The model gets the fixed rules and this restaurant's facts, prompt-cached.
    expect($fake->requests[0]['system'][0]['text'])->toBe(PromptBuilder::RULES)
        ->and($fake->requests[0]['system'][1]['text'])->toContain('Saffron Table')
        ->and($fake->requests[0]['system'][1]['cache_control'])->toBe(['type' => 'ephemeral']);
});

it('runs tools with server-built context and returns every result to the model', function () {
    $tenant = assistantRestaurant();
    app()->bind(ToolRegistry::class, fn () => new ToolRegistry([new EchoContextTool]));
    $fake = fakeLlm()->push(
        FakeProvider::toolCall('echo_context', ['word' => 'hi', 'tenant_id' => 999], 'toolu_1'),
        FakeProvider::toolCall('drop_tables', [], 'toolu_2'),
        FakeProvider::toolCall('echo_context', ['word' => str_repeat('x', 50)], 'toolu_3'),
        FakeProvider::text('Done.'),
    );

    $this->postJson(site($tenant, 'site/assistant/messages'), ['message' => 'go'])->assertOk()->assertJson(['reply' => 'Done.']);

    $results = fn (int $i): array => end($fake->requests[$i]['messages'])['content'][0];
    $first = $results(1);
    expect($first['tool_use_id'])->toBe('toolu_1')->and($first['is_error'])->toBeFalse()
        ->and(json_decode($first['content'], true))->toMatchArray(['word' => 'hi', 'tenant' => 'saffron-table'])
        ->and(json_decode($first['content'], true))->not->toHaveKey('tenant_id');
    expect($results(2))->toMatchArray(['tool_use_id' => 'toolu_2', 'is_error' => true, 'content' => 'Unknown tool.']);
    expect($results(3)['is_error'])->toBeTrue()->and($results(3)['content'])->toStartWith('Invalid input');
    expect($fake->requests[0]['tools'][0])->toMatchArray(['name' => 'echo_context', 'strict' => true]);
});

it('keeps conversations apart between restaurants', function () {
    $a = assistantRestaurant('saffron-table');
    $b = assistantRestaurant('harbour-noodles');
    fakeLlm()->push(FakeProvider::text('Hi from A'));

    $this->postJson(site($a, 'site/assistant/messages'), ['message' => 'secret order for A'])->assertOk();
    $this->getJson(site($b, 'site/assistant'))->assertOk()->assertJson(['conversation' => null, 'messages' => []]);

    $b->run(fn () => expect(AiConversation::query()->count())->toBe(0)->and(AiMessage::query()->count())->toBe(0));
    $a->run(fn () => expect(AiConversation::query()->count())->toBe(1));
});

it('never reopens a signed-in customer conversation for someone else in the same browser', function () {
    $tenant = assistantRestaurant();
    $customer = $tenant->run(fn () => customerOf($tenant)->refresh());
    fakeLlm()->push(FakeProvider::text('Hi Ama'));

    $this->actingAs($customer, 'customer')->postJson(site($tenant, 'site/assistant/messages'), ['message' => 'my usual please'])->assertOk();
    $this->getJson(site($tenant, 'site/assistant'))->assertJsonPath('messages.0.text', 'my usual please');

    auth('customer')->logout();
    $this->getJson(site($tenant, 'site/assistant'))->assertOk()->assertJson(['conversation' => null, 'messages' => []]);
});

it('answers politely when the model is unavailable', function () {
    $tenant = assistantRestaurant();
    fakeLlm()->push(new LlmException('timeout', true));

    $this->postJson(site($tenant, 'site/assistant/messages'), ['message' => 'hello'])->assertOk()->assertJson(['failed' => true]);
    $tenant->run(fn () => expect(AiEvent::query()->where('type', 'error')->count())->toBe(1));
});

it('stops at the monthly message limit set on the plan', function () {
    $tenant = assistantRestaurant();
    $plan = app(TenantPlan::class)->current($tenant);
    Plan::query()->whereKey($plan?->id)->update(['limits' => json_encode([UsageMetric::AiMessagesPerMonth->value => 1])]);
    app(TenantPlan::class)->forget();
    $fake = fakeLlm();

    $this->postJson(site($tenant, 'site/assistant/messages'), ['message' => 'one'])->assertOk();
    app(TenantPlan::class)->forget();
    $this->postJson(site($tenant, 'site/assistant/messages'), ['message' => 'two'])->assertStatus(429)->assertJson(['limit' => true]);
    expect($fake->requests)->toHaveCount(1);
});

it('rejects empty and overlong messages', function () {
    $tenant = assistantRestaurant();
    fakeLlm();

    $this->postJson(site($tenant, 'site/assistant/messages'), ['message' => ''])->assertUnprocessable();
    $this->postJson(site($tenant, 'site/assistant/messages'), ['message' => str_repeat('a', 501)])->assertUnprocessable();
});
