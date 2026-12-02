{{--
    Permission matrix for a role (mode "role": state = list of permission keys) or a person (mode "user":
    state = { key: { effect: allow|deny, expires_at, reason } }, inherited = { key: [role names] }).
    Switches/selects with labels; sensitive permissions ask for confirmation before they are switched on.
    Any action implies its module's list/view (implies = { key: [needed keys] } from PermissionRegistry).
--}}
@php
    $mode = $mode ?? 'role';
    $groups = collect(app(\App\Support\Platform\PermissionRegistry::class)->grouped())
        ->map(fn ($modules, $group) => ['group' => $group, 'modules' => collect($modules)->map(fn ($perms, $label) => ['label' => $label, 'perms' => $perms])->values()->all()])
        ->values()->all();
    $implies = $implies ?? app(\App\Support\Platform\PermissionRegistry::class)->impliesMap();
@endphp
@once
<script>
    window.permissionMatrix = (cfg) => ({
        state: cfg.state, mode: cfg.mode, groups: cfg.groups, inherited: cfg.inherited || {}, locked: cfg.locked, implies: cfg.implies || {},
        search: '', onlyOn: false, pending: null, open: {}, initial: null, note: '',
        init() {
            // Normalise first ([] from PHP means "nothing" in both modes), then remember the canonical form: hydration never marks the form dirty.
            if (this.mode === 'role' && !Array.isArray(this.state)) this.state = Object.values(this.state || {});
            if (this.mode === 'user' && (Array.isArray(this.state) || !this.state)) this.state = {};
            this.initial = this.canon();
            this.groups.forEach((g) => g.modules.forEach((m) => { this.open[m.label] = this.changed(m); }));
        },
        canon() {
            const sort = (v) => Array.isArray(v) ? v.map(sort) : (v && typeof v === 'object' ? Object.keys(v).sort().reduce((o, k) => { if (v[k] !== null && v[k] !== undefined && v[k] !== '') o[k] = sort(v[k]); return o; }, {}) : v);
            return JSON.stringify(this.mode === 'role' ? [...new Set(Object.values(this.state || {}))].sort() : sort(this.state || {}));
        },
        dirty() { return this.initial !== null && this.canon() !== this.initial; },
        all() { return this.groups.flatMap((g) => g.modules.flatMap((m) => m.perms)); },
        keys() { return this.all().map((p) => p.key); },
        label(k) { const p = this.all().find((x) => x.key === k); return p ? p.label : k; },
        changed(m) { return m.perms.some((p) => this.mode === 'role' ? this.on(p.key) : !!(this.state || {})[p.key]); },
        isOpen(m) { return this.search.trim() !== '' || !!this.open[m.label]; },
        expandAll(v) { this.groups.forEach((g) => g.modules.forEach((m) => { this.open[m.label] = v; })); },
        on(k) {
            if (this.mode === 'role') return Object.values(this.state || {}).includes(k);
            const o = (this.state || {})[k];
            if (o && o.effect === 'deny') return false;
            if (o && o.effect === 'allow') return true;
            return !!this.inherited[k];
        },
        source(k) { const o = (this.state || {})[k]; return o ? o.effect : (this.inherited[k] ? 'role' : 'none'); },
        pill(k) {
            const s = this.source(k);
            if (s === 'role') return @js(__('from role')) + ' ' + this.inherited[k].join(', ');
            if (s === 'allow') return @js(__('Allowed for this user'));
            if (s === 'deny') return @js(__('Denied for this user'));
            return @js(__('not allowed'));
        },
        visible(p) {
            const q = this.search.trim().toLowerCase();
            return (!q || (p.label + ' ' + p.key + ' ' + (p.description || '')).toLowerCase().includes(q)) && (!this.onlyOn || this.on(p.key));
        },
        count() { return this.keys().filter((k) => this.on(k)).length; },
        dependents(k) { return Object.keys(this.implies).filter((d) => this.implies[d].includes(k)); },
        toggle(p, value) {
            if (value && p.sensitive && !this.on(p.key)) { this.pending = { p, value }; return; }
            this.apply(p.key, value);
        },
        confirmPending() { const { p, value } = this.pending; this.pending = null; this.mode === 'role' ? this.apply(p.key, value) : this.setOverride(p.key, value); },
        // Switching an action on adds the list/view it needs; switching a view off removes what depends on it.
        apply(k, v, quiet) {
            const s = new Set(Object.values(this.state || {}));
            const extra = v ? (this.implies[k] || []).filter((x) => !s.has(x)) : this.dependents(k).filter((x) => s.has(x));
            v ? s.add(k) : s.delete(k);
            extra.forEach((x) => v ? s.add(x) : s.delete(x));
            this.state = [...s];
            if (!quiet && extra.length) this.note = (v ? @js(__('Also switched on (needed):')) : @js(__('Also switched off (depends on it):'))) + ' ' + extra.map((x) => this.label(x)).join(', ');
        },
        moduleState(m) { const n = m.perms.filter((p) => this.on(p.key)).length; return n === 0 ? 'none' : (n === m.perms.length ? 'all' : 'some'); },
        setModule(m, v) {
            if (v && m.perms.some((p) => p.sensitive && !this.on(p.key)) && !confirm(@js(__('This includes sensitive permissions. Enable them all?')))) return;
            m.perms.forEach((p) => this.apply(p.key, v, true));
        },
        selectAll() { if (confirm(@js(__('Enable every permission, including sensitive ones?')))) this.state = this.keys(); },
        clearAll() { this.state = []; },
        readOnly() { this.state = this.all().filter((p) => ['view_any', 'view', 'access'].includes(p.ability) || p.module === 'widgets' || ['reports.view', 'audit_log.view', 'system_health.view'].includes(p.key)).map((p) => p.key); },
        setEffect(p, effect) {
            if (effect === 'allow' && p.sensitive && !this.on(p.key)) { this.pending = { p, value: 'allow' }; return; }
            this.setOverride(p.key, effect);
        },
        setOverride(k, effect) {
            const s = { ...(this.state || {}) };
            if (!effect) delete s[k]; else s[k] = { ...(s[k] || {}), effect };
            let extra = [];
            if (effect === 'allow') extra = (this.implies[k] || []).filter((x) => !this.on(x));
            if (effect === 'deny') extra = this.dependents(k).filter((x) => this.on(x));
            extra.forEach((x) => { s[x] = { ...(s[x] || {}), effect }; });
            this.state = s;
            if (extra.length) this.note = (effect === 'allow' ? @js(__('Also allowed (needed):')) : @js(__('Also denied (depends on it):'))) + ' ' + extra.map((x) => this.label(x)).join(', ');
        },
        setExpiry(k, date) { const s = { ...(this.state || {}) }; if (s[k]) { s[k] = { ...s[k], expires_at: date || null }; this.state = s; } },
    });
</script>
@endonce
<div x-data="permissionMatrix({ state: $wire.$entangle('{{ $getStatePath() }}'), mode: @js($mode), groups: @js($groups), inherited: @js($inherited ?? []), locked: @js($locked ?? false), implies: @js($implies) })"
    class="grid w-full min-w-0 gap-4" x-on:beforeunload.window="if (dirty()) { $event.preventDefault(); $event.returnValue = '' }">

    <template x-if="locked">
        <p class="rounded-xl border border-primary-300 bg-primary-50 p-4 font-semibold dark:bg-white/5">{{ __('All permissions. The Super admin role always has every permission and cannot be edited.') }}</p>
    </template>

    <div x-show="!locked" class="sticky top-16 z-10 grid gap-2 rounded-xl border bg-white p-3 shadow-sm dark:bg-gray-900">
        <div class="flex flex-wrap items-center gap-2">
            <label class="sr-only" for="pm-search">{{ __('Search permissions') }}</label>
            <input id="pm-search" type="search" x-model="search" placeholder="{{ __('Search permissions') }}" class="fi-input min-w-48 grow rounded-lg border px-3 py-2 text-sm">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="onlyOn" class="rounded"> {{ __('Show only enabled') }}</label>
            <button type="button" class="rounded-lg border px-3 py-1.5 text-sm font-semibold" @click="expandAll(true)">{{ __('Expand all') }}</button>
            <button type="button" class="rounded-lg border px-3 py-1.5 text-sm font-semibold" @click="expandAll(false)">{{ __('Collapse all') }}</button>
            <template x-if="mode === 'role'">
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="rounded-lg border px-3 py-1.5 text-sm font-semibold" @click="selectAll()">{{ __('Select all') }}</button>
                    <button type="button" class="rounded-lg border px-3 py-1.5 text-sm font-semibold" @click="clearAll()">{{ __('Clear all') }}</button>
                    <button type="button" class="rounded-lg border px-3 py-1.5 text-sm font-semibold" @click="readOnly()">{{ __('Read-only preset') }}</button>
                </div>
            </template>
            <p class="ms-auto text-sm font-semibold" aria-live="polite"><span x-text="count()"></span> {{ __('of') }} <span x-text="keys().length"></span> {{ __('permissions enabled') }}
                <span x-show="dirty()" x-cloak class="ms-2 rounded-full bg-warning-100 px-2 py-0.5 text-xs text-warning-800">{{ __('Unsaved changes') }}</span></p>
        </div>
        <p class="text-xs text-gray-500">{{ __('Any action on a module also needs its list and view permissions; they are switched on automatically.') }}</p>
        <p x-show="note" x-cloak class="flex items-start justify-between gap-2 rounded-lg bg-sky-50 px-3 py-2 text-xs text-sky-900 dark:bg-white/5 dark:text-sky-200" aria-live="polite">
            <span x-text="note"></span><button type="button" class="font-semibold" @click="note = ''" aria-label="{{ __('Close') }}">×</button>
        </p>
    </div>

    <template x-for="g in groups" :key="g.group">
        <section x-show="!locked && g.modules.some(m => m.perms.some(p => visible(p)))" class="w-full min-w-0 rounded-xl border bg-white dark:bg-gray-900">
            <h3 class="sticky top-[11rem] z-[5] rounded-t-xl border-b bg-gray-50 px-4 py-2 text-sm font-bold uppercase tracking-wide dark:bg-gray-800" x-text="g.group"></h3>
            <template x-for="m in g.modules" :key="m.label">
                <div x-show="m.perms.some(p => visible(p))" class="border-b last:border-b-0">
                    <div class="flex items-center justify-between gap-3 px-4 py-3">
                        <button type="button" class="flex grow items-center gap-2 text-start font-semibold" @click="open[m.label] = !open[m.label]" :aria-expanded="isOpen(m).toString()">
                            <span x-text="isOpen(m) ? '▾' : '▸'" aria-hidden="true"></span><span x-text="m.label"></span>
                            <span class="text-xs font-normal text-gray-500" x-text="'(' + m.perms.filter(p => on(p.key)).length + '/' + m.perms.length + ')'"></span>
                        </button>
                        <label x-show="mode === 'role'" class="flex items-center gap-2 text-sm">
                            <input type="checkbox" class="rounded" :checked="moduleState(m) === 'all'" :indeterminate="moduleState(m) === 'some'" @change="setModule(m, $event.target.checked)">
                            {{ __('All') }}
                        </label>
                    </div>
                    <ul x-show="isOpen(m)" class="divide-y border-t">
                        <template x-for="p in m.perms" :key="p.key">
                            <li x-show="visible(p)" class="flex flex-wrap items-start gap-3 px-4 py-3 sm:flex-nowrap" :class="on(p.key) ? 'bg-primary-50/40 dark:bg-white/5' : ''">
                                <template x-if="mode === 'role'">
                                    <button type="button" role="switch" :id="'pm-' + p.key" :aria-checked="on(p.key).toString()" :aria-label="p.label" @click="toggle(p, !on(p.key))"
                                        class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 rounded-full transition" :class="on(p.key) ? 'bg-primary-600' : 'bg-gray-300 dark:bg-gray-600'">
                                        <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all" :class="on(p.key) ? 'start-[1.375rem]' : 'start-0.5'"></span>
                                    </button>
                                </template>
                                <div class="min-w-0 grow">
                                    <p class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-bold" x-text="p.label"></span>
                                        <span x-show="p.sensitive" class="rounded-full bg-red-600 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">{{ __('Sensitive') }}</span>
                                    </p>
                                    <p x-show="p.description" class="text-sm text-gray-500 dark:text-gray-400" x-text="p.description"></p>
                                    <p class="mt-0.5 break-all font-mono text-[11px] text-gray-400" x-text="p.key"></p>
                                </div>
                                <template x-if="mode === 'user'">
                                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                                        <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                            :class="{ 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200': source(p.key) === 'role', 'bg-green-600 text-white': source(p.key) === 'allow', 'bg-red-600 text-white': source(p.key) === 'deny', 'border border-gray-300 text-gray-500': source(p.key) === 'none' }"
                                            x-text="pill(p.key)"></span>
                                        <label class="sr-only" :for="'pe-' + p.key">{{ __('Override') }}</label>
                                        <select :id="'pe-' + p.key" class="rounded-md border px-2 py-1 text-xs" :value="state[p.key]?.effect ?? ''" @change="setEffect(p, $event.target.value); $event.target.value = state[p.key]?.effect ?? ''">
                                            <option value="">{{ __('Inherit') }}</option>
                                            <option value="allow">{{ __('Allow') }}</option>
                                            <option value="deny">{{ __('Deny') }}</option>
                                        </select>
                                        <template x-if="state[p.key]">
                                            <label class="flex items-center gap-1 text-xs">{{ __('until') }}
                                                <input type="date" class="rounded-md border px-1.5 py-0.5 text-xs" :value="(state[p.key].expires_at ?? '').slice(0, 10)" @change="setExpiry(p.key, $event.target.value)">
                                            </label>
                                        </template>
                                    </div>
                                </template>
                            </li>
                        </template>
                    </ul>
                </div>
            </template>
        </section>
    </template>

    {{-- Confirmation before a sensitive permission is switched on. --}}
    <div x-show="pending" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4" role="dialog" aria-modal="true" aria-labelledby="pm-confirm-title" @keydown.escape.window="pending = null">
        <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl dark:bg-gray-900">
            <h4 id="pm-confirm-title" class="text-lg font-bold">{{ __('Enable a sensitive permission?') }}</h4>
            <p class="mt-2 text-sm"><strong x-text="pending?.p.label"></strong> — <span x-text="pending?.p.description ?? ''"></span></p>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" class="rounded-lg border px-3 py-2 text-sm font-semibold" @click="pending = null">{{ __('Cancel') }}</button>
                <button type="button" class="rounded-lg bg-danger-600 px-3 py-2 text-sm font-semibold text-white" @click="confirmPending()" x-init="$watch('pending', v => v && $nextTick(() => $el.focus()))">{{ __('Enable') }}</button>
            </div>
        </div>
    </div>
</div>
