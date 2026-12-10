<?php

declare(strict_types=1);

namespace App\Support\Ai;

use App\Models\Branch;
use App\Models\Integration;
use App\Models\User;
use App\Support\Assistant\Llm\AnthropicProvider;
use App\Support\Assistant\Llm\FakeProvider;
use App\Support\Assistant\Llm\LlmProvider;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Bring-your-own-key for one restaurant. The owner's Anthropic key lives in the tenant's encrypted
 * integration row (provider "anthropic", branch 0 = whole restaurant); the raw key never leaves the
 * server. Both the website concierge and the assistant module resolve their provider through here:
 * a valid, enabled tenant key -> Anthropic with that key; otherwise the rules/fake fallback. The
 * platform key is used only when a platform setting opts in (default off).
 */
final class TenantAi
{
    public const string PROVIDER = 'anthropic';

    /** Models an owner may choose. Keys are Anthropic model ids. */
    public const array MODELS = [
        'claude-haiku-5-5' => 'Claude Haiku 5.5 — fastest, cheapest',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5 — balanced',
        'claude-opus-5-5' => 'Claude Opus 5.5 — most capable',
    ];

    /** @var array<int, Integration|null> Keyed by tenant id, so switching tenants never reuses a row. */
    private array $cache = [];

    private function row(): Integration
    {
        $id = (int) (tenant()?->getTenantKey() ?? 0);
        if (! array_key_exists($id, $this->cache)) {
            // The AI key is restaurant-wide; one row per tenant, read regardless of which branch holds it.
            $this->cache[$id] = Integration::query()->where('provider', self::PROVIDER)->first();
        }

        return $this->cache[$id] ?? (new Integration)->forceFill([
            'provider' => self::PROVIDER, 'branch_id' => $this->branchId(), 'driver' => 'live', 'is_enabled' => false, 'config' => [],
        ]);
    }

    private function branchId(): int
    {
        return (int) Branch::query()->orderBy('id')->value('id');
    }

    public function forget(): void
    {
        $this->cache = [];
    }

    public function enabled(): bool
    {
        return $this->row()->is_enabled && $this->hasKey();
    }

    public function hasKey(): bool
    {
        return self::looksValid((string) ($this->row()->config['api_key'] ?? ''));
    }

    public function model(): string
    {
        $model = (string) ($this->row()->config['model'] ?? '');

        return array_key_exists($model, self::MODELS) ? $model : 'claude-haiku-5-5';
    }

    public function last4(): ?string
    {
        $key = (string) ($this->row()->config['api_key'] ?? '');

        return $key === '' ? null : mb_substr($key, -4);
    }

    public function savedAt(): ?string
    {
        return $this->row()->config['saved_at'] ?? null;
    }

    public function savedBy(): ?string
    {
        return $this->row()->config['saved_by'] ?? null;
    }

    /** @return array{key: string, model: string}|null The credentials to call Anthropic with, or null to fall back. */
    public function credentials(): ?array
    {
        if ($this->enabled()) {
            return ['key' => (string) $this->row()->config['api_key'], 'model' => $this->model()];
        }

        if (config('assistant.allow_platform_key') === true) {
            $platform = config('services.anthropic.key');
            if (is_string($platform) && $platform !== '') {
                return ['key' => $platform, 'model' => (string) config('assistant.model')];
            }
        }

        return null;
    }

    /** Which engine answers right now: "anthropic" when a key resolves, otherwise "fake". */
    public function source(): string
    {
        return $this->credentials() !== null ? 'anthropic' : 'fake';
    }

    /** The assistant-module provider for the current tenant. */
    public function provider(): LlmProvider
    {
        $credentials = $this->credentials();

        return $credentials !== null
            ? new AnthropicProvider($credentials['key'], $credentials['model'])
            : new FakeProvider;
    }

    /** Record (or clear) the owner's key and choices. The key is never written to the log. */
    public function store(?string $key, string $model, bool $enabled, User $by): void
    {
        $row = $this->row();
        $config = $row->config ?? [];
        $config['model'] = array_key_exists($model, self::MODELS) ? $model : 'claude-haiku-5-5';

        if (filled($key)) {
            $config['api_key'] = $key;
            $config['saved_at'] = now()->toDateString();
            $config['saved_by'] = $by->name;
        }

        $row->forceFill([
            'provider' => self::PROVIDER, 'branch_id' => $row->branch_id ?: $this->branchId(), 'driver' => 'live',
            'is_enabled' => $enabled && self::looksValid((string) ($config['api_key'] ?? '')),
            'config' => $config,
        ])->save();

        activity('settings')->causedBy($by)->event('ai.key.saved')
            ->withProperties([
                'model' => $config['model'],
                'enabled' => $row->is_enabled,
                'last4' => isset($config['api_key']) ? mb_substr((string) $config['api_key'], -4) : null,
            ])
            ->log('AI assistant key saved');
        $this->forget();
    }

    public function remove(User $by): void
    {
        $row = $this->row();
        if ($row->exists) {
            $row->forceFill([
                'is_enabled' => false,
                'config' => Arr::except($row->config ?? [], ['api_key', 'saved_at', 'saved_by']),
            ])->save();
        }

        activity('settings')->causedBy($by)->event('ai.key.removed')->log('AI assistant key removed');
        $this->forget();
    }

    /**
     * Test the key the owner just typed, or (when the field is blank) the one already saved. The raw
     * stored key never leaves this method.
     *
     * @return array{ok: bool, error?: string}
     */
    public function testCurrent(?string $candidate, string $model): array
    {
        $key = filled($candidate) ? (string) $candidate : (string) ($this->row()->config['api_key'] ?? '');
        if ($key === '') {
            return ['ok' => false, 'error' => __('Enter a key first, or save one.')];
        }

        return $this->test($key, $model);
    }

    public static function looksValid(string $key): bool
    {
        return str_starts_with($key, 'sk-ant-') && mb_strlen($key) >= 20;
    }

    /**
     * A tiny real request so the owner knows the key works. The response is never stored.
     *
     * @return array{ok: bool, error?: string}
     */
    public function test(string $key, string $model): array
    {
        if (! self::looksValid($key)) {
            return ['ok' => false, 'error' => __('That key does not look right. Anthropic keys start with "sk-ant-".')];
        }

        try {
            $response = Http::timeout(10)->withHeaders([
                'x-api-key' => $key,
                'anthropic-version' => '2023-06-01',
            ])->post('https://api.anthropic.com/v1/messages', [
                'model' => array_key_exists($model, self::MODELS) ? $model : 'claude-haiku-5-5',
                'max_tokens' => 1,
                'messages' => [['role' => 'user', 'content' => 'ping']],
            ]);
        } catch (Throwable) {
            return ['ok' => false, 'error' => __('Could not reach Anthropic. Check the network and try again.')];
        }

        if ($response->successful()) {
            return ['ok' => true];
        }

        return ['ok' => false, 'error' => match ($response->status()) {
            401, 403 => __('That key was refused. Check it and try again.'),
            402 => __('That account has no credit. Add credit at console.anthropic.com.'),
            429 => __('Rate limited. Wait a moment and try again.'),
            default => __('Anthropic returned an error (:code).', ['code' => $response->status()]),
        }];
    }
}
