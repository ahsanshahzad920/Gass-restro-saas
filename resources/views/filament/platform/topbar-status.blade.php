{{-- Compact System status in the topbar: one dot (green when queue + scheduler are healthy, amber
     otherwise) linking to System health. Replaces the old sidebar-footer card so the rail foot stays clear. --}}
@php
    $oldest = \Illuminate\Support\Facades\DB::table('jobs')->min('created_at');
    $queueOk = $oldest === null || (int) $oldest >= now()->subMinutes(10)->getTimestamp();
    $beat = \Illuminate\Support\Facades\Cache::get('scheduler:heartbeat');
    $schedOk = $beat !== null && \Carbon\CarbonImmutable::parse((string) $beat)->gte(now()->subMinutes(5));
    $ok = $queueOk && $schedOk;
    $title = __('Queue: :q · Scheduler: :s', [
        'q' => $queueOk ? __('running') : __('stalled'),
        's' => $schedOk ? __('running') : __('not running'),
    ]);
    $canHealth = auth()->user()?->canPlatform('system_health.view') ?? false;
@endphp
@if ($canHealth)
    <a href="{{ url('admin/health') }}" title="{{ $title }}"
        class="mr-3 inline-flex items-center gap-1.5 rounded-full border border-gray-200 px-2.5 py-1 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">
        <span @class(['size-2 rounded-full', 'bg-green-500' => $ok, 'bg-amber-500' => ! $ok])></span>
        <span class="hidden sm:inline">{{ __('System') }}</span>
    </a>
@endif
