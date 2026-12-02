<x-filament-widgets::widget>
    @php($problems = $this->problems())
    @php($setup = $this->setup())
    @if ($setup)
        <div class="mb-3 rounded-xl border border-warning-300 bg-warning-50 p-4 text-warning-900 dark:border-warning-700 dark:bg-warning-950 dark:text-warning-100" role="status">
            <p class="font-bold">{{ __('Setup needed') }}</p>
            <ul class="mt-1 list-disc ps-5 text-sm">@foreach ($setup as [$text, $link])<li>{{ $text }} <a href="{{ $link }}" class="font-semibold underline">{{ __('Fix') }}</a></li>@endforeach</ul>
        </div>
    @endif
    @if ($problems)
        <div class="rounded-xl border border-danger-300 bg-danger-50 p-4 text-danger-900 dark:border-danger-700 dark:bg-danger-950 dark:text-danger-100" role="alert">
            <p class="font-bold">{{ __('Background processing is not running') }}</p>
            <ul class="mt-1 list-disc ps-5 text-sm">@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul>
            <p class="mt-2 text-sm">{{ __('How to fix: run a queue worker (Supervisor) and add the scheduler cron line — see docs/DEPLOY.md.') }}
                @if (auth()->user()?->canPlatform('system_health.view'))<a href="{{ url('admin/health') }}" class="font-semibold underline">{{ __('Open System health') }}</a>@endif
                @if (app()->isLocal())<button type="button" wire:click="dismiss" class="ms-3 font-semibold underline">{{ __('Dismiss for 24h (local only)') }}</button>@endif</p>
        </div>
    @endif
</x-filament-widgets::widget>
