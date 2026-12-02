{{-- Sidebar "System status": queue, scheduler and last webhook, green/amber dots, links to System health. --}}
@php
    $oldest = \Illuminate\Support\Facades\DB::table('jobs')->min('created_at');
    $queueOk = $oldest === null || (int) $oldest >= now()->subMinutes(10)->getTimestamp();
    $beat = \Illuminate\Support\Facades\Cache::get('scheduler:heartbeat');
    $schedOk = $beat !== null && \Carbon\CarbonImmutable::parse((string) $beat)->gte(now()->subMinutes(5));
    $hook = \App\Models\WebhookEvent::query()->max('created_at');
    $rows = [
        [__('Queue'), $queueOk, $queueOk ? __('Running') : __('Stalled')],
        [__('Scheduler'), $schedOk, $schedOk ? __('Running') : __('Not running')],
        [__('Last webhook'), $hook !== null, $hook ? \Carbon\CarbonImmutable::parse($hook)->diffForHumans(short: true) : __('None yet')],
    ];
    $canHealth = auth()->user()?->canPlatform('system_health.view') ?? false;
@endphp
<div class="m-3 rounded-[14px] bg-[var(--card-tint)] p-3" x-show="$store.sidebar.isOpen">
    <p class="mb-2 text-[13px] font-semibold text-[var(--text-strong)]">{{ __('System status') }}</p>
    <ul class="grid gap-1.5 text-[12px]">
        @foreach ($rows as [$label, $ok, $text])
            <li class="flex items-center justify-between gap-2"><span class="flex items-center gap-2"><span @class(['size-2 rounded-full', 'bg-green-600' => $ok, 'bg-amber-500' => ! $ok])></span>{{ $label }}</span><span class="text-[var(--text-muted)]">{{ $text }}</span></li>
        @endforeach
    </ul>
    @if ($canHealth)<a href="{{ url('admin/health') }}" class="mt-2 block text-[12px] font-semibold text-[var(--coral-700)] underline">{{ __('Open System health') }}</a>@endif
</div>
