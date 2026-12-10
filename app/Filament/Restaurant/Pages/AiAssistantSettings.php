<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Support\Ai\TenantAi;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Bring-your-own-key for the AI assistant and the website concierge. The owner enters their Anthropic
 * key here; it is stored encrypted and never shown again (only the last four digits). With no key the
 * site falls back to the rule-based concierge. The raw key never reaches the browser or the logs.
 */
class AiAssistantSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-sparkles';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 135;

    protected static ?string $slug = 'ai-assistant-settings';

    protected string $view = 'filament.restaurant.ai-assistant';

    public bool $enabled = false;

    public string $model = 'claude-haiku-5-5';

    /** Write-only: what the owner types. Never pre-filled, cleared after every save. */
    public ?string $apiKey = null;

    public static function getNavigationLabel(): string
    {
        return __('AI assistant');
    }

    public function getTitle(): string
    {
        return __('AI assistant');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.edit') ?? false;
    }

    private function ai(): TenantAi
    {
        return app(TenantAi::class);
    }

    public function mount(): void
    {
        $ai = $this->ai();
        $this->enabled = $ai->enabled();
        $this->model = $ai->model();
        $this->apiKey = null;
    }

    /** @return array<string, string> */
    public function modelOptions(): array
    {
        return TenantAi::MODELS;
    }

    public function hasKey(): bool
    {
        return $this->ai()->hasKey();
    }

    public function last4(): ?string
    {
        return $this->ai()->last4();
    }

    public function savedAt(): ?string
    {
        return $this->ai()->savedAt();
    }

    public function savedBy(): ?string
    {
        return $this->ai()->savedBy();
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);

        if (filled($this->apiKey) && ! TenantAi::looksValid((string) $this->apiKey)) {
            Notification::make()->danger()->title(__('That key does not look right.'))
                ->body(__('Anthropic keys start with "sk-ant-".'))->send();

            return;
        }

        if (! $this->hasKey() && blank($this->apiKey)) {
            Notification::make()->warning()->title(__('Enter your Anthropic API key first.'))->send();

            return;
        }

        $this->ai()->store($this->apiKey, $this->model, $this->enabled, auth()->user());
        $this->apiKey = null;
        $this->enabled = $this->ai()->enabled();

        Notification::make()->success()->title(__('AI assistant settings saved'))->send();
    }

    public function testConnection(): void
    {
        abort_unless(self::canAccess(), 403);

        $result = $this->ai()->testCurrent($this->apiKey, $this->model);

        if ($result['ok']) {
            Notification::make()->success()->title(__('Connection OK'))
                ->body(__('Anthropic accepted the key.'))->send();

            return;
        }

        Notification::make()->danger()->title(__('Connection failed'))
            ->body($result['error'] ?? __('Unknown error.'))->send();
    }

    public function remove(): void
    {
        abort_unless(self::canAccess(), 403);

        $this->ai()->remove(auth()->user());
        $this->apiKey = null;
        $this->enabled = false;

        Notification::make()->success()->title(__('API key removed'))->send();
    }
}
