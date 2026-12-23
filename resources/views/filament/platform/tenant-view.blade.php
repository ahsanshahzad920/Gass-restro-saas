<x-filament-panels::page>
    @php
        $t = $this->tenant();
        $o = $this->overview();
        $sub = $this->currentSubscription();
        $money = fn (int $m, string $c) => (new \App\Support\Money\Money($m, $c))->format();
        $pill = 'rounded-full px-2.5 py-0.5 text-xs font-bold';
        $tz = \App\Support\UserTime::zone();
    @endphp

    {{-- Header --}}
    <section class="flex flex-wrap items-center gap-4 rounded-xl border bg-white p-5 dark:bg-gray-900">
        <span class="grid size-16 place-items-center overflow-hidden rounded-2xl bg-primary-50 text-2xl font-extrabold text-primary-700">
            @if ($o['logo'])<img src="{{ $o['logo'] }}" alt="" class="size-full object-cover">@else{{ mb_substr($t->name, 0, 1) }}@endif
        </span>
        <div class="min-w-0 grow">
            <p class="flex flex-wrap items-center gap-2">
                <span @class([$pill, 'bg-success-100 text-success-800' => $t->status->value === 'active', 'bg-danger-100 text-danger-800' => $t->status->value !== 'active'])>{{ $t->status->label() }}</span>
                @if ($sub)<span class="{{ $pill }} bg-gray-100 text-gray-800">{{ __(str_replace('_', ' ', ucfirst($sub->status->value))) }}</span>@endif
                @if ($sub?->plan?->type === 'complimentary')<span class="{{ $pill }} bg-primary-100 text-primary-800">{{ __('Comp') }}</span>@endif
                @if ($t->is_demo)<span class="{{ $pill }} bg-gray-200 text-gray-700">{{ __('Demo') }}</span>@endif
                @if ($t->is_test)<span class="{{ $pill }} bg-warning-100 text-warning-800">{{ __('Test') }}</span>@endif
                @if ($t->trashed())<span class="{{ $pill }} bg-danger-100 text-danger-800">{{ __('Deleted :d — purged after 30 days', ['d' => $t->deleted_at?->toFormattedDateString()]) }}</span>@endif
            </p>
            <p class="mt-1 text-sm text-gray-500">{{ $t->slug }}.{{ config('dinein.central_domain') }}</p>
        </div>
        <dl class="grid grid-cols-3 gap-6 text-sm">
            <div><dt class="text-gray-500">{{ __('Plan') }}</dt><dd class="font-semibold">{{ $sub?->plan?->name ?? __('No plan') }}</dd></div>
            <div><dt class="text-gray-500">MRR</dt><dd class="font-semibold">{{ $o['mrr'] }}</dd></div>
            <div><dt class="text-gray-500">{{ __('Created') }}</dt><dd class="font-semibold">{{ $t->created_at?->tz($tz)->toFormattedDateString() }}</dd></div>
        </dl>
    </section>

    <div x-data="{ tab: (location.hash || '#overview').slice(1) }" x-init="$watch('tab', v => history.replaceState(null, '', '#' + v))">
        <nav class="flex flex-wrap gap-1 border-b" role="tablist" aria-label="{{ __('Restaurant') }}">
            @foreach (['overview' => __('Overview'), 'subscription' => __('Subscription'), 'payments' => __('Payments & invoices'), 'domains' => __('Domains'), 'staff' => __('Staff'), 'activity' => __('Activity'), 'notes' => __('Notes')] as $key => $label)
                <button type="button" role="tab" :aria-selected="(tab === '{{ $key }}').toString()" @click="tab = '{{ $key }}'"
                    class="-mb-px border-b-2 px-3 py-2 text-sm font-semibold" :class="tab === '{{ $key }}' ? 'border-primary-600 text-primary-700' : 'border-transparent text-gray-500'">{{ $label }}</button>
            @endforeach
        </nav>

        <div class="mt-4">
            {{-- Overview --}}
            <section x-show="tab === 'overview'" class="grid gap-4 lg:grid-cols-2">
                <dl class="grid gap-2 rounded-xl border bg-white p-5 text-sm dark:bg-gray-900">
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">{{ __('Owner') }}</dt><dd class="text-end font-semibold">{{ $t->owner?->name }}<br>{{ $t->owner?->email }} {{ $t->owner?->phone }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">{{ __('Address') }}</dt><dd class="text-end">{{ collect([$o['branch']?->address_line1, $o['branch']?->city, $o['branch']?->region, $o['branch']?->postal_code])->filter()->implode(', ') ?: '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">{{ __('Country') }}</dt><dd>{{ $t->country_code ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">{{ __('Timezone') }}</dt><dd>{{ $t->timezone }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">{{ __('Currency') }}</dt><dd>{{ $t->currency_code }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">{{ __('Website theme') }}</dt><dd>{{ $o['theme'] ?? '—' }}</dd></div>
                </dl>
                <div class="grid gap-3 rounded-xl border bg-white p-5 dark:bg-gray-900">
                    <h3 class="font-semibold">{{ __('Usage against the plan') }}</h3>
                    @foreach ($this->usage() as $u)
                        @php($pct = $u['limit'] ? min(100, (int) round($u['used'] / max(1, $u['limit']) * 100)) : 0)
                        <div>
                            <p class="flex justify-between text-sm"><span>{{ $u['label'] }}</span><span class="font-semibold">{{ number_format($u['used']) }} / {{ $u['limit'] === null ? __('no limit') : number_format($u['limit']) }}</span></p>
                            @if ($u['limit'])<div class="mt-1 h-2 rounded-full bg-gray-100" role="meter" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $u['label'] }}"><div @class(['h-full rounded-full', 'bg-danger-500' => $pct >= 90, 'bg-warning-500' => $pct >= 70 && $pct < 90, 'bg-primary-500' => $pct < 70]) style="width: {{ $pct }}%"></div></div>@endif
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Subscription --}}
            <section x-show="tab === 'subscription'" x-cloak class="rounded-xl border bg-white p-5 dark:bg-gray-900">
                <ol class="relative ms-3 border-s ps-6">
                    @forelse ($this->subscriptions() as $s)
                        <li class="mb-5">
                            <span class="absolute -start-1.5 mt-1.5 size-3 rounded-full {{ $s->isLive() ? 'bg-success-500' : 'bg-gray-300' }}"></span>
                            <p class="font-semibold">{{ $s->plan?->name }} · {{ $money($s->amount_minor, $s->currency_code) }} / {{ $s->interval->value }} · {{ __(str_replace('_', ' ', ucfirst($s->status->value))) }}{{ $s->cancel_at_period_end ? ' · '.__('ends at period end') : '' }}</p>
                            <p class="text-sm text-gray-500">{{ $s->gateway->name }} · {{ __('started :d', ['d' => $s->created_at?->toFormattedDateString()]) }}@if ($s->current_period_ends_at) · {{ __('period ends :d', ['d' => $s->current_period_ends_at->toFormattedDateString()]) }}@endif @if ($s->ended_at) · {{ __('ended :d', ['d' => $s->ended_at->toFormattedDateString()]) }}@endif @if ($s->coupon) · {{ $s->coupon->code }}@endif</p>
                        </li>
                    @empty
                        <li class="text-gray-500">{{ __('No subscriptions yet.') }}</li>
                    @endforelse
                </ol>
                <h3 class="mt-6 border-t pt-4 font-bold">{{ __('Billing events') }}</h3>
                <ul class="mt-2 divide-y text-sm">
                    @forelse ($this->billingEvents() as $a)
                        <li class="flex flex-wrap justify-between gap-2 py-2"><span>{{ $a->description }}@if ($a->causer) <span class="text-gray-500">· {{ $a->causer->name }}</span>@endif</span>
                            <time class="text-gray-500" datetime="{{ $a->created_at?->toIso8601String() }}" title="{{ $a->created_at?->tz($tz)->format('M j, Y g:i A T') }}">{{ $a->created_at?->tz($tz)->format('M j, Y g:i A') }}</time></li>
                    @empty
                        <li class="py-2 text-gray-500">{{ __('No billing events yet.') }}</li>
                    @endforelse
                </ul>
            </section>

            {{-- Payments --}}
            <section x-show="tab === 'payments'" x-cloak class="overflow-x-auto rounded-xl border bg-white dark:bg-gray-900">
                <table class="w-full text-sm">
                    <thead><tr class="border-b"><th class="p-3 text-start">{{ __('Date') }}</th><th class="p-3 text-start">{{ __('Invoice') }}</th><th class="p-3 text-end">{{ __('Amount') }}</th><th class="p-3 text-start">{{ __('Status') }}</th><th class="p-3"></th></tr></thead>
                    <tbody class="divide-y">
                        @forelse ($this->payments() as $p)
                            <tr>
                                <td class="p-3">{{ ($p->paid_at ?? $p->created_at)?->toFormattedDateString() }}</td>
                                <td class="p-3">{{ $p->invoice?->number ?? '—' }}</td>
                                <td class="p-3 text-end">{{ $money($p->amount_minor, $p->currency_code) }}@if ($p->refunded_minor)<br><span class="text-xs text-warning-700">{{ __('refunded :a', ['a' => $money($p->refunded_minor, $p->currency_code)]) }}</span>@endif</td>
                                <td class="p-3">{{ __(str_replace('_', ' ', ucfirst($p->status->value))) }}</td>
                                <td class="p-3 text-end">@if ($p->invoice)<a class="font-semibold text-primary-600 underline" target="_blank" href="{{ \Illuminate\Support\Facades\URL::signedRoute('billing.invoice', $p->invoice->ulid) }}">PDF</a>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-3 text-gray-500">{{ __('No payments yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>

            {{-- Domains --}}
            @php($canDomains = auth()->user()?->canPlatform('tenants.update') ?? false)
            @php($cname = config('dinein.dns.cname_target'))
            @php($ips = (array) config('dinein.dns.ips'))
            <section x-show="tab === 'domains'" x-cloak class="grid gap-4">
                <div class="rounded-xl border bg-white dark:bg-gray-900">
                    <ul class="divide-y text-sm">
                        <li class="p-4"><strong>{{ $t->slug.'.'.config('dinein.central_domain') }}</strong> · {{ __('subdomain') }} <span class="{{ $pill }} bg-gray-100 text-gray-700">{{ __('Always on') }}</span></li>
                        @foreach ($this->domains() as $d)
                            @php($type = $d->getAttributes()['type'] ?? 'custom')
                            @php($verified = $d->isVerified())
                            <li class="grid gap-2 p-4">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <span><strong>{{ $d->domain }}</strong> · {{ __($type ?: 'custom') }}
                                        @if ($d->is_primary)<span class="{{ $pill }} bg-primary-100 text-primary-800">{{ __('Primary') }}</span>@endif
                                        <br><span class="text-gray-500">DNS: {{ $d->dns_status->value ?? $d->getAttributes()['dns_status'] ?? '—' }} · SSL: {{ $d->ssl_status->value ?? $d->getAttributes()['ssl_status'] ?? '—' }}</span>
                                    </span>
                                    @if ($type !== 'subdomain' && $canDomains)
                                        <span class="flex flex-wrap gap-2">
                                            <x-filament::button size="xs" color="gray" wire:click="verifyDomain({{ $d->id }})">{{ __('Verify now') }}</x-filament::button>
                                            @if ($verified && ! $d->is_primary)<x-filament::button size="xs" color="gray" wire:click="makeDomainPrimary({{ $d->id }})">{{ __('Make primary') }}</x-filament::button>@endif
                                            <x-filament::button size="xs" color="danger" wire:click="removeDomain({{ $d->id }})" wire:confirm="{{ __('Remove :domain?', ['domain' => $d->domain]) }}">{{ __('Remove') }}</x-filament::button>
                                        </span>
                                    @endif
                                </div>
                                {{-- DNS records to set (shown until verified). --}}
                                @if ($type !== 'subdomain' && ! $verified)
                                    <div class="rounded-lg bg-gray-50 p-3 text-xs dark:bg-white/5">
                                        <p class="mb-1 font-semibold text-gray-600 dark:text-gray-300">{{ __('Add these DNS records at the domain registrar:') }}</p>
                                        <table class="w-full tabular-nums">
                                            <tbody class="align-top">
                                                <tr><td class="pr-3 font-semibold">TXT</td><td class="pr-3 break-all">{{ $d->txtName() }}</td><td class="break-all">{{ $d->verification_token }}</td></tr>
                                                @if ($cname)
                                                    <tr><td class="pr-3 font-semibold">CNAME</td><td class="pr-3 break-all">{{ $d->domain }}</td><td class="break-all">{{ $cname }}</td></tr>
                                                @else
                                                    @foreach ($ips as $ip)<tr><td class="pr-3 font-semibold">A</td><td class="pr-3 break-all">{{ $d->domain }}</td><td class="break-all">{{ $ip }}</td></tr>@endforeach
                                                @endif
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>

                @if ($canDomains)
                    <form wire:submit="addDomain" class="flex flex-wrap items-end gap-2 rounded-xl border bg-white p-4 dark:bg-gray-900">
                        <label class="grid gap-1 text-sm">
                            <span class="font-semibold">{{ __('Add custom domain') }}</span>
                            <input type="text" wire:model="newDomain" placeholder="shop.example.com" class="fi-input rounded-lg border px-3 py-2" />
                        </label>
                        <x-filament::button type="submit">{{ __('Add domain') }}</x-filament::button>
                        @error('newDomain')<p class="w-full text-sm text-danger-600">{{ $message }}</p>@enderror
                    </form>
                @endif
            </section>

            {{-- Staff --}}
            <section x-show="tab === 'staff'" x-cloak class="rounded-xl border bg-white dark:bg-gray-900">
                <ul class="divide-y text-sm">
                    @foreach ($this->staff() as $m)
                        <li class="flex flex-wrap justify-between gap-2 p-4"><span><strong>{{ $m->user?->name }}</strong> · {{ $m->user?->email }}</span><span class="text-gray-500">{{ $m->status->value ?? $m->status }} · {{ __('last sign-in :d', ['d' => $m->user?->last_login_at?->diffForHumans() ?? __('never')]) }}</span></li>
                    @endforeach
                </ul>
            </section>

            {{-- Activity --}}
            <section x-show="tab === 'activity'" x-cloak class="rounded-xl border bg-white dark:bg-gray-900">
                <ul class="divide-y text-sm">
                    @forelse ($this->activity() as $a)
                        <li class="p-3"><time class="text-gray-500" datetime="{{ $a->created_at?->toIso8601String() }}" title="{{ $a->created_at?->tz($tz)->format('M j, Y g:i A T') }}">{{ $a->created_at?->tz($tz)->format('M j, Y g:i A') }}</time> · <strong>{{ $a->causer?->name ?? __('System') }}</strong> · {{ $a->description }}</li>
                    @empty
                        <li class="p-3 text-gray-500">{{ __('No activity yet.') }}</li>
                    @endforelse
                </ul>
            </section>

            {{-- Notes --}}
            <section x-show="tab === 'notes'" x-cloak class="grid gap-4">
                @if (auth()->user()?->canPlatform('tenants.update'))
                    <form wire:submit="addNote" class="grid gap-2 rounded-xl border bg-white p-4 dark:bg-gray-900">
                        <label for="note" class="text-sm font-semibold">{{ __('Internal note (only platform staff see it)') }}</label>
                        <textarea id="note" wire:model="note" rows="3" maxlength="5000" class="fi-input rounded-lg border px-3 py-2"></textarea>
                        @error('note')<p class="text-sm text-danger-600">{{ $message }}</p>@enderror
                        <div><x-filament::button type="submit">{{ __('Add note') }}</x-filament::button></div>
                    </form>
                @endif
                <ul class="grid gap-2">
                    @forelse ($this->notes() as $n)
                        {{-- The note body is passed via a data attribute (HTML-escaped by Blade) and read in
                             JS, so text with quotes, newlines or </script> can never break the Alpine expression. --}}
                        <li wire:key="note-{{ $n->id }}" data-body="{{ $n->body }}" x-data="{ editing: false, body: '' }" x-init="body = $el.dataset.body" class="rounded-xl border bg-white p-4 text-sm dark:bg-gray-900">
                            <p x-show="!editing" class="whitespace-pre-line">{{ $n->body }}</p>
                            <div x-show="editing" x-cloak class="grid gap-2">
                                <label class="sr-only" for="note-edit-{{ $n->id }}">{{ __('Edit note') }}</label>
                                <textarea id="note-edit-{{ $n->id }}" x-model="body" rows="3" maxlength="5000" class="fi-input rounded-lg border px-3 py-2"></textarea>
                                <div class="flex gap-2">
                                    <x-filament::button size="xs" x-on:click="$wire.updateNote({{ $n->id }}, body).then(() => editing = false)">{{ __('Save') }}</x-filament::button>
                                    <x-filament::button size="xs" color="gray" x-on:click="editing = false; body = $root.dataset.body">{{ __('Cancel') }}</x-filament::button>
                                </div>
                            </div>
                            <p class="mt-2 flex flex-wrap items-center gap-2 text-xs text-gray-500">{{ $n->user?->name ?? __('Unknown') }} · <time datetime="{{ $n->created_at?->toIso8601String() }}" title="{{ $n->created_at?->tz($tz)->format('M j, Y g:i A T') }}">{{ $n->created_at?->tz($tz)->format('M j, Y g:i A') }}</time>@if ($n->updated_at && $n->created_at && $n->updated_at->gt($n->created_at->addSeconds(5))) · {{ __('edited') }}@endif
                                @if ($this->canChangeNote($n))
                                    <button type="button" x-show="!editing" x-on:click="editing = true" class="ms-auto font-semibold text-primary-700 underline">{{ __('Edit') }}</button>
                                    <button type="button" x-show="!editing" wire:click="mountAction('deleteNote', { note: {{ $n->id }} })" class="font-semibold text-danger-700 underline">{{ __('Delete') }}</button>
                                @endif
                            </p>
                        </li>
                    @empty
                        <li class="text-sm text-gray-500">{{ __('No notes yet.') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-filament-panels::page>
