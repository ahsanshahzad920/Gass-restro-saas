@use('App\Enums\TenantStatus')
<x-layouts.app :title="__('Restaurants')" wide :nav="[['label' => __('Restaurants'), 'url' => route('admin.restaurants'), 'active' => true]]">
    <h1 class="text-3xl font-extrabold">{{ __('Restaurants') }}</h1>

    <section class="card mt-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-lg font-bold">{{ __('Require manual approval for new restaurants') }}</h2>
            <p class="text-ink-soft">{{ $requiresApproval ? __('On. New restaurants wait for your decision.') : __('Off. New restaurants go live with a verified email and a plan or trial.') }}</p>
        </div>
        <form method="POST" action="{{ route('admin.settings.approval') }}">
            @csrf @method('PUT')
            <input type="hidden" name="require_approval" value="{{ $requiresApproval ? 0 : 1 }}">
            <button type="submit" class="button button-quiet">{{ $requiresApproval ? __('Turn off') : __('Turn on') }}</button>
        </form>
    </section>

    <nav aria-label="{{ __('Filter') }}" class="mt-8 flex gap-2 overflow-x-auto pb-1">
        <a href="{{ route('admin.restaurants') }}" class="whitespace-nowrap rounded-full px-4 py-2 font-semibold {{ $status ? 'bg-card' : 'bg-basil-700 text-white' }}">{{ __('All') }}</a>
        @foreach (TenantStatus::cases() as $case)
            <a href="{{ route('admin.restaurants', ['status' => $case->value]) }}" class="whitespace-nowrap rounded-full px-4 py-2 font-semibold {{ $status === $case ? 'bg-basil-700 text-white' : 'bg-card' }}">{{ $case->label() }}@if ($case === TenantStatus::PendingReview && $inReview) ({{ $inReview }})@endif</a>
        @endforeach
    </nav>

    <div class="card mt-4 overflow-x-auto p-0">
        <table class="w-full min-w-[40rem] text-start">
            <thead class="border-b border-line text-sm text-ink-soft"><tr>@foreach ([__('Restaurant'), __('Owner'), __('Status'), __('Joined')] as $heading)<th scope="col" class="px-5 py-3 text-start font-semibold">{{ $heading }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($tenants as $tenant)
                    <tr class="border-b border-line last:border-0">
                        <td class="px-5 py-4"><a class="link" href="{{ route('admin.restaurants.show', $tenant->ulid) }}">{{ $tenant->name }}</a><br><span class="text-sm text-ink-soft" dir="ltr">{{ $tenant->subdomain() }}</span></td>
                        <td class="px-5 py-4">{{ $tenant->owner?->name }}</td><td class="px-5 py-4"><x-status :status="$tenant->status" /></td><td class="px-5 py-4 tabular-nums">{{ $tenant->created_at->toDateString() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-5 py-10 text-center text-ink-soft">{{ __('No restaurants here yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $tenants->links() }}</div>
</x-layouts.app>
