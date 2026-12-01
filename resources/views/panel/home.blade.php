@use('App\Enums\TenantStatus')
<x-layouts.panel :title="$tenant->name">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-extrabold">{{ $tenant->name }}</h1>
        <x-status :status="$tenant->status" />
    </div>

    @if ($tenant->status->allowsDashboard())
        {{-- The back office (menu, orders, POS, kitchen, reports) lives in the restaurant panel. --}}
        <section class="panel mt-8 flex flex-wrap items-center justify-between gap-4 p-6">
            <div>
                <h2 class="text-2xl font-bold">{{ __('Back office') }}</h2>
                <p class="mt-1 text-ink-soft">{{ __('Menu, orders, POS, kitchen screen, stock, customers and reports.') }}</p>
            </div>
            <a href="{{ url('manage/'.$tenant->slug) }}" class="btn btn-primary">{{ __('Open the back office') }}</a>
        </section>
    @endif

    @if ($tenant->status === TenantStatus::PendingReview)
        <section class="panel p-6 mt-8">
            <h2 class="text-2xl font-bold">{{ __('We are looking at your restaurant') }}</h2>
            <p class="mt-3 max-w-prose text-ink-soft">{{ __('Everything is set up and with our team. You will get an email as soon as we decide. You can keep working on your menu in the meantime.') }}</p>
        </section>
    @elseif ($tenant->status === TenantStatus::Rejected)
        <section class="panel p-6 mt-8 border-danger">
            <h2 class="text-2xl font-bold">{{ __('A few changes are needed') }}</h2>
            <p class="mt-3 max-w-prose">{{ $tenant->rejection_reason }}</p>
            @if ($tenant->owner_id === auth()->id())
                <form method="POST" action="{{ route('panel.resubmit', $tenant->slug) }}" class="mt-5">@csrf<button type="submit" class="btn btn-primary">{{ __('Send for review again') }}</button></form>
            @endif
        </section>
    @elseif ($tenant->status === TenantStatus::Pending)
        <section class="panel p-6 mt-8">
            <h2 class="text-2xl font-bold">{{ __('Two steps until you are live') }}</h2>
            <ol class="mt-5 space-y-3">
                @foreach ([[$ownerVerified, __('Confirm your email address')], [$hasPlan, __('Choose a plan or start a trial')]] as [$done, $label])
                    <li class="flex items-center gap-3">
                        <span class="grid size-7 shrink-0 place-items-center rounded-full {{ $done ? 'bg-primary text-on-primary' : 'border-2 border-line-strong' }}" aria-hidden="true">{{ $done ? '✓' : '' }}</span>
                        <span class="{{ $done ? 'text-ink-soft line-through' : 'font-semibold' }}">{{ $label }}</span><span class="sr-only">{{ $done ? __('Done') : __('To do') }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
    @else
        <section class="panel p-6 mt-8">
            <h2 class="text-2xl font-bold">{{ __('Your website is live') }}</h2>
            <p class="mt-3"><a class="link break-all" href="{{ $tenant->url() }}" dir="ltr">{{ $tenant->url() }}</a></p>
        </section>
    @endif
</x-layouts.panel>
