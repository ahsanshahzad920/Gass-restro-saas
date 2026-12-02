{{-- Top bar: name and role next to the avatar (hidden on small screens). --}}
@php
    $u = auth()->user();
    $role = null;
    if ($u instanceof \App\Models\User) {
        $platform = $u->platformRole();
        $role = $platform !== null
            ? __(\App\Models\User::PLATFORM_ROLES[$platform] ?? $platform)
            : (\App\Enums\TenantRole::tryFrom((string) rescue(fn () => $u->roles->first()?->getAttribute('name'), '', false))?->label());
    }
@endphp
@if ($u)
    <div class="ms-2 hidden text-end leading-tight sm:block">
        <p class="text-[14px] font-semibold text-[var(--text-strong)]">{{ $u->name }}</p>
        @if ($role)<p class="text-[13px] text-[var(--text-muted)]">{{ $role }}</p>@endif
    </div>
@endif
