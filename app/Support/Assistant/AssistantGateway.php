<?php

declare(strict_types=1);

namespace App\Support\Assistant;

use App\Enums\UsageMetric;
use App\Models\AiConversation;
use App\Models\Customer;
use App\Models\Tenant;
use App\Support\Assistant\Llm\LlmException;
use App\Support\Assistant\Llm\LlmProvider;
use App\Support\Assistant\Tools\ToolContext;
use App\Support\Assistant\Tools\ToolRegistry;
use App\Support\Tenancy\TenantPlan;

/**
 * One guest message in, one assistant reply out. Runs the tool loop on the server: the model can only
 * ask for registered tools, which run inside the active restaurant with server-built context.
 * Submitting an order is not a tool; only the guest's Confirm button can do that.
 */
final readonly class AssistantGateway
{
    public function __construct(
        private LlmProvider $llm,
        private ToolRegistry $tools,
        private ConversationStore $store,
        private PromptBuilder $prompt,
        private TenantPlan $plan,
    ) {}

    public function limitReached(Tenant $tenant): bool
    {
        return ! $this->plan->allows($tenant, UsageMetric::AiMessagesPerMonth);
    }

    public function reply(Tenant $tenant, AiConversation $conversation, ?Customer $customer, string $text): AssistantReply
    {
        $this->store->append($conversation, 'user', [['type' => 'text', 'text' => $text]]);
        $this->store->event($conversation, 'message');

        $context = new ToolContext($tenant, $conversation, $customer);
        $system = $this->prompt->system($tenant);
        $definitions = $this->tools->definitions();
        $in = 0;
        $out = 0;
        $answer = null;

        try {
            for ($round = 0; $round < (int) config('assistant.max_tool_rounds'); $round++) {
                $response = $this->llm->complete($system, $this->store->history($conversation), $definitions);
                $in += $response->tokensIn;
                $out += $response->tokensOut;

                if ($response->stopReason === 'refusal') {
                    $answer = __('Sorry, I can not help with that. I can help you choose from the menu.');
                    break;
                }

                $this->store->append($conversation, 'assistant', $response->content, $response->tokensIn, $response->tokensOut);

                $calls = $response->toolCalls();
                if ($calls === [] || $response->stopReason !== 'tool_use') {
                    $answer = $response->text();
                    break;
                }

                // All results of one turn go back in a single message.
                $results = array_map(function (array $call) use ($context): array {
                    $result = $this->tools->call((string) $call['name'], (array) ($call['input'] ?? []), $context);

                    return ['type' => 'tool_result', 'tool_use_id' => (string) $call['id'], 'content' => $result['content'], 'is_error' => $result['is_error']];
                }, $calls);
                $this->store->append($conversation, 'user', $results);
            }
        } catch (LlmException $e) {
            report($e);
            $this->store->event($conversation, 'error', ['retryable' => $e->retryable]);

            return $this->finish($conversation, __('Sorry, I am having trouble right now. Please try again in a moment, or order from the menu.'), $in, $out, failed: true);
        }

        if ($answer === null || $answer === '') {
            $answer = __('Sorry, I could not finish that. Could you say it another way?');
        }

        return $this->finish($conversation, $answer, $in, $out);
    }

    private function finish(AiConversation $conversation, string $text, int $in, int $out, bool $failed = false): AssistantReply
    {
        $conversation->forceFill([
            'message_count' => $conversation->message_count + 1,
            'tokens_in' => $conversation->tokens_in + $in,
            'tokens_out' => $conversation->tokens_out + $out,
            'last_activity_at' => now(),
        ])->save();

        return new AssistantReply($conversation->ulid, $text, $failed);
    }
}
