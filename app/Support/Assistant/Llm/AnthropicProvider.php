<?php

declare(strict_types=1);

namespace App\Support\Assistant\Llm;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Core\Exceptions\RetryableException;

/**
 * Claude through the official Anthropic PHP SDK. The key stays on the server: either the tenant's own
 * key passed in (bring-your-own-key, resolved by TenantAi) or, when none is given, the platform key.
 */
final class AnthropicProvider implements LlmProvider
{
    private ?Client $client = null;

    public function __construct(private readonly ?string $apiKey = null, private readonly ?string $model = null) {}

    public function complete(array $system, array $messages, array $tools): LlmResponse
    {
        try {
            $message = $this->client()->messages->create(
                maxTokens: (int) config('assistant.max_tokens'),
                messages: $messages,
                model: $this->model ?? (string) config('assistant.model'),
                outputConfig: ['effort' => (string) config('assistant.effort')],
                system: $system,
                toolChoice: ['type' => 'auto'],
                tools: $tools === [] ? null : $tools,
                requestOptions: ['timeout' => (float) config('assistant.timeout'), 'maxRetries' => 1],
            );
        } catch (RateLimitException $e) {
            throw new LlmException('The assistant is busy.', true, $e);
        } catch (RetryableException|APIConnectionException $e) {
            throw new LlmException('The assistant could not be reached.', true, $e);
        } catch (APIStatusException|APIException $e) {
            throw new LlmException('The assistant request failed.', false, $e);
        }

        $content = array_map(fn ($block): array => (array) json_decode((string) json_encode($block), true), $message->content);

        return new LlmResponse(
            $content,
            (string) ($message->stopReason ?? 'end_turn'),
            (int) $message->usage->inputTokens,
            (int) $message->usage->outputTokens,
        );
    }

    private function client(): Client
    {
        $key = $this->apiKey ?? config('services.anthropic.key');
        if (! is_string($key) || $key === '') {
            throw new LlmException('The assistant is not configured.');
        }

        return $this->client ??= new Client(apiKey: $key);
    }
}
