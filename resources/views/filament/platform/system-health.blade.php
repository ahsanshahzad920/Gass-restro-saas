<x-filament-panels::page>
    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="{{ __('Checks') }}">
        @foreach ($this->checks() as $check)
            <article @if (! empty($check['anchor'])) id="{{ $check['anchor'] }}" @endif class="scroll-mt-24 rounded-xl border bg-white p-4 target:ring-2 target:ring-primary-500 dark:bg-gray-900">
                <p class="flex items-center gap-2 font-semibold">
                    <span @class(['inline-block size-2.5 rounded-full', 'bg-success-500' => $check['ok'], 'bg-danger-500' => ! $check['ok']]) aria-hidden="true"></span>
                    {{ $check['label'] }}
                    <span class="sr-only">{{ $check['ok'] ? __('OK') : __('Needs attention') }}</span>
                </p>
                <p class="mt-1 text-sm">{{ $check['value'] }}</p>
                @if (! $check['ok'] && isset($check['hint']))<p class="mt-1 text-xs text-gray-500">{{ $check['hint'] }}</p>@endif
                @if (! empty($check['command']))
                    <pre class="mt-2 overflow-x-auto rounded-lg bg-gray-50 p-2 text-xs leading-relaxed text-gray-700 dark:bg-white/5 dark:text-gray-200" style="white-space:pre-wrap">{{ $check['command'] }}</pre>
                @endif
            </article>
        @endforeach
    </section>

    @php($hooks = $this->failedHooks())
    @if ($hooks->isNotEmpty())
        <section class="rounded-xl border bg-white p-4 dark:bg-gray-900" aria-labelledby="hooks-title">
            <h2 id="hooks-title" class="font-semibold">{{ __('Failed billing webhooks') }}</h2>
            <ul class="mt-2 divide-y text-sm">
                @foreach ($hooks as $hook)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span><strong>{{ $hook->gateway->name }}</strong> {{ $hook->event_type }} · {{ $hook->created_at?->diffForHumans() }} · {{ \Illuminate\Support\Str::limit((string) $hook->error, 120) }}</span>
                        @if (auth()->user()?->canPlatform('webhooks.reprocess'))<x-filament::button size="xs" color="gray" wire:click="retryHook({{ $hook->id }})">{{ __('Retry') }}</x-filament::button>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-filament-panels::page>
