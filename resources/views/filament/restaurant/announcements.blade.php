{{-- Platform announcements for this restaurant's plan. Each one can be dismissed on this device. --}}
@php
    $tenant = tenant();
    $plan = $tenant instanceof \App\Models\Tenant ? app(\App\Support\Tenancy\TenantPlan::class)->current($tenant) : null;
    $items = $tenant ? \App\Models\Announcement::query()->showing()->latest('id')->limit(5)->get()->filter(fn ($a) => $a->reaches($plan, $tenant)) : collect();
    $tones = ['info' => 'border-sky-300 bg-sky-50 text-sky-950', 'warning' => 'border-amber-300 bg-amber-50 text-amber-950', 'success' => 'border-emerald-300 bg-emerald-50 text-emerald-950'];
@endphp
@foreach ($items as $a)
    <div x-data="{ gone: (() => { try { return localStorage.getItem('ann-{{ $a->id }}') === '1' } catch { return false } })() }" x-show="!gone"
        class="mb-4 flex items-start gap-3 rounded-xl border p-4 {{ $tones[$a->tone] ?? $tones['info'] }}" role="status">
        <div class="grow">
            <p class="font-semibold">{{ $a->title }}</p>
            <p class="mt-1 whitespace-pre-line text-sm">{{ $a->body }}</p>
        </div>
        <button type="button" class="shrink-0 rounded p-1 hover:bg-black/5" aria-label="{{ __('Dismiss') }}"
            @click="gone = true; try { localStorage.setItem('ann-{{ $a->id }}', '1') } catch {}; fetch('{{ route('announcements.read', $a->id) }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' } })"><x-ui.icon name="x" class="size-4" /></button>
    </div>
@endforeach
