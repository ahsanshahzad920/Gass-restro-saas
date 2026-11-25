@use('App\Enums\DomainDnsStatus')
<x-layouts.panel :title="__('Domains')">
    <h1 class="text-3xl font-extrabold">{{ __('Domains') }}</h1>
    <p class="mt-2 text-ink-soft">{{ __('Your website is always available at:') }} <a class="link break-all" dir="ltr" href="{{ $tenant->url(host: $tenant->subdomain()) }}">{{ $tenant->subdomain() }}</a></p>

    <section class="card mt-6">
        <h2 class="text-xl font-bold">{{ __('Connect your own domain') }}</h2>
        <form method="POST" action="{{ route('panel.domains.store', $tenant->slug) }}" class="mt-4 grid gap-4 sm:grid-cols-[1fr_auto] sm:items-end">
            @csrf
            <x-field :label="__('Domain')" name="domain" placeholder="menu.yourrestaurant.com" autocapitalize="none" spellcheck="false" required dir="ltr" />
            <button type="submit" class="button button-primary min-h-12">{{ __('Add domain') }}</button>
        </form>
    </section>

    @foreach ($domains as $domain)
        <section class="card mt-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="break-all text-xl font-bold" dir="ltr">{{ $domain->domain }}</h2>
                <span class="rounded-full px-3 py-1 text-sm font-semibold {{ $domain->isVerified() ? 'bg-basil-100 text-basil-900' : ($domain->dns_status === DomainDnsStatus::Failed ? 'bg-beet-50 text-beet-800' : 'bg-marigold-100 text-marigold-900') }}">
                    {{ $domain->isVerified() ? ($domain->is_primary ? __('Connected, main address') : __('Connected')) : ($domain->dns_status === DomainDnsStatus::Failed ? __('Disconnected') : __('Waiting for DNS')) }}</span>
            </div>
            @if ($domain->dns_error)<p class="mt-3 font-medium text-beet-800">{{ $domain->dns_error }}</p>@endif

            @unless ($domain->isVerified())
                <p class="mt-4">{{ __('Sign in where you bought the domain and add these records. Changes can take up to a day to spread, and we check for you.') }}</p>
                <ol class="mt-4 space-y-4">
                    @foreach (array_filter([
                        [__('Prove the domain is yours'), 'TXT', $domain->txtName(), $domain->verification_token],
                        [__('Point a subdomain to us'), 'CNAME', $domain->domain, $cname],
                        $ips ? [__('Or, for a domain without a subdomain'), 'A / AAAA', $domain->domain, implode(', ', $ips)] : null,
                    ]) as [$why, $type, $host, $target])
                        <li class="rounded-control border border-line bg-paper p-4">
                            <p class="font-semibold">{{ $why }}</p>
                            <dl class="mt-2 grid grid-cols-[4.5rem_minmax(0,1fr)] gap-x-3 gap-y-1 text-sm">
                                <dt class="text-ink-soft">{{ __('Type') }}</dt><dd><code>{{ $type }}</code></dd>
                                <dt class="text-ink-soft">{{ __('Name') }}</dt><dd class="break-all" dir="ltr"><code>{{ $host }}</code></dd>
                                <dt class="text-ink-soft">{{ __('Value') }}</dt><dd class="break-all" dir="ltr"><code>{{ $target }}</code></dd>
                            </dl>
                            <button type="button" class="link mt-2 text-sm" data-copy="{{ $target }}" data-copied="{{ __('Copied') }}">{{ __('Copy value') }}</button>
                        </li>
                    @endforeach
                </ol>
                <p class="mt-4 text-sm text-ink-soft">{{ __('Keep the TXT record in place. Some providers add the domain to the name for you, so enter only the part before it. If you use a proxy, turn it off for this record.') }}</p>
            @endunless

            <div class="mt-5 flex flex-wrap gap-3">
                @unless ($domain->isVerified())
                    <form method="POST" action="{{ route('panel.domains.check', [$tenant->slug, $domain->id]) }}">@csrf<button type="submit" class="button button-primary">{{ __('Check now') }}</button></form>
                @endunless
                @if ($domain->isVerified() && ! $domain->is_primary)
                    <form method="POST" action="{{ route('panel.domains.primary', [$tenant->slug, $domain->id]) }}">@csrf @method('PUT')<button type="submit" class="button button-quiet">{{ __('Make main address') }}</button></form>
                @endif
                <form method="POST" action="{{ route('panel.domains.destroy', [$tenant->slug, $domain->id]) }}" data-confirm="{{ __('Remove this domain?') }}">@csrf @method('DELETE')<button type="submit" class="button button-quiet">{{ __('Remove') }}</button></form>
            </div>
        </section>
    @endforeach
</x-layouts.panel>
