@use('App\Enums\MembershipStatus')
@use('App\Enums\TenantRole')
<x-layouts.panel :title="__('Staff')">
    <h1 class="text-3xl font-extrabold">{{ __('Staff') }}</h1>

    <section class="card mt-6">
        <h2 class="text-xl font-bold">{{ __('Invite someone') }}</h2>
        <form method="POST" action="{{ route('panel.staff.invite', $tenant->slug) }}" class="mt-4 grid gap-4 sm:grid-cols-[1fr_12rem_auto] sm:items-end">
            @csrf
            <x-field :label="__('Email')" name="email" type="email" required />
            <div>
                <label for="role" class="mb-1.5 block font-semibold">{{ __('Role') }}</label>
                <select id="role" name="role" class="control">@foreach ($roles as $role)<option value="{{ $role->value }}" @selected(old('role') === $role->value)>{{ $role->label() }}</option>@endforeach</select>
            </div>
            <button type="submit" class="button button-primary min-h-12">{{ __('Send invite') }}</button>
        </form>
    </section>

    @if ($invitations->isNotEmpty())
        <h2 class="mt-10 text-xl font-bold">{{ __('Waiting for an answer') }}</h2>
        @foreach ($invitations as $invitation)
            <div class="card mt-3 flex flex-wrap items-center justify-between gap-3">
                <div><p class="break-all font-semibold">{{ $invitation->email }}</p><p class="text-sm text-ink-soft">{{ TenantRole::tryFrom($invitation->role)?->label() }}, {{ __('expires :when', ['when' => $invitation->expires_at->diffForHumans()]) }}</p></div>
                <form method="POST" action="{{ route('panel.staff.revoke', [$tenant->slug, $invitation->id]) }}">@csrf @method('DELETE')<button type="submit" class="button button-quiet">{{ __('Cancel') }}</button></form>
            </div>
        @endforeach
    @endif

    <h2 class="mt-10 text-xl font-bold">{{ __('Team') }}</h2>
    @foreach ($memberships as $membership)
        <div class="card mt-3 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="font-semibold">{{ $membership->user->name }}</p>
                <p class="break-all text-sm text-ink-soft">{{ $membership->user->email }}, {{ $membership->user->roles->map(fn ($role) => TenantRole::tryFrom($role->name)?->label() ?? $role->name)->implode(', ') }}</p>
            </div>
            @if ($membership->user_id !== $tenant->owner_id && $membership->user_id !== auth()->id())
                <form method="POST" action="{{ route('panel.staff.toggle', [$tenant->slug, $membership->id]) }}">@csrf @method('PUT')<button type="submit" class="button button-quiet">{{ $membership->status === MembershipStatus::Active ? __('Remove access') : __('Restore access') }}</button></form>
            @endif
        </div>
    @endforeach

    @if ($isOwner)
        <section class="card mt-10">
            <h2 class="text-xl font-bold">{{ __('Two-factor for staff') }}</h2>
            <p class="mt-2 text-ink-soft">{{ __('Owners always use it. You can require it from everyone who works here.') }}</p>
            <form method="POST" action="{{ route('panel.staff.security', $tenant->slug) }}" class="mt-4">
                @csrf @method('PUT')
                <input type="hidden" name="require_staff_two_factor" value="{{ $tenant->require_staff_two_factor ? 0 : 1 }}">
                <button type="submit" class="button button-quiet">{{ $tenant->require_staff_two_factor ? __('Make it optional') : __('Require it') }}</button>
            </form>
        </section>
    @endif
</x-layouts.panel>
