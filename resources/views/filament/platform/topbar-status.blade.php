{{-- Compact System status in the topbar: one coloured dot (green = healthy, amber = degraded,
     red = background processing down) linking to System health, with a details tooltip. --}}
@php
    $oldest = \Illuminate\Support\Facades\DB::table('jobs')->min('created_at');
    $queueOk = $oldest === null || (int) $oldest >= now()->subMinutes(10)->getTimestamp();
    $beat = \Illuminate\Support\Facades\Cache::get('scheduler:heartbeat');
    $schedOk = $beat !== null && \Carbon\CarbonImmutable::parse((string) $beat)->gte(now()->subMinutes(5));
    $backupAt = \App\Models\PlatformBackup::query()->max('created_at');
    $backupOk = $backupAt !== null && \Carbon\CarbonImmutable::parse($backupAt)->gt(now()->subDays(2));

    // Red when processing is down (queue or scheduler), amber when only backups are stale, else green.
    [$color, $label] = match (true) {
        ! $queueOk || ! $schedOk => ['#dc2626', __('Attention')],
        ! $backupOk => ['#d97706', __('Degraded')],
        default => ['#16a34a', __('Healthy')],
    };
    $title = implode(' · ', [
        __('Queue: :s', ['s' => $queueOk ? __('OK') : __('stalled')]),
        __('Scheduler: :s', ['s' => $schedOk ? __('OK') : __('not running')]),
        __('Last backup: :s', ['s' => $backupAt ? \Carbon\CarbonImmutable::parse($backupAt)->diffForHumans() : __('never')]),
    ]);
    $canHealth = auth()->user()?->canPlatform('system_health.view') ?? false;
@endphp
@if ($canHealth)
    <a href="{{ url('admin/health') }}" title="{{ $title }}" aria-label="{{ __('System status: :label. :details', ['label' => $label, 'details' => $title]) }}"
        class="mr-3 inline-flex items-center gap-2 rounded-full border border-gray-200 px-2.5 py-1 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">
        <span class="inline-block size-2.5 shrink-0 rounded-full" style="background-color: {{ $color }}"></span>
        <span class="hidden sm:inline">{{ __('System') }}</span>
    </a>
@endif
