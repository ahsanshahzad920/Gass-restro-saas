{{--
    Permission matrix for a role (mode "role": state = list of permission keys) or a person (mode "user":
    state = { key: { effect: allow|deny, expires_at, reason } }, inherited = { key: [role names] }).
    Real checkboxes/selects with labels; sensitive permissions ask for confirmation before they are switched on.
--}}
@php
    $mode = $mode ?? 'role';
    $groups = collect(app(\App\Support\Platform\PermissionRegistry::class)->grouped())
        ->map(fn ($modules, $group) => ['group' => $group, 'modules' => collect($modules)->map(fn ($perms, $label) => ['label' => $label, 'perms' => $perms])->values()->all()])
        ->values()->all();
@endphp
@once
<script>
    window.permissionMatrix = (cfg) => ({
        state: cfg.state, mode: cfg.mode, groups: cfg.groups, inherited: cfg.inherited || {}, locked: cfg.locked,
        search: '', onlyOn: false, pending: null, open: {}, initial: null,
        init() { this.initial = JSON.stringify(this.normal()); if (this.mode === 'role' && !Array.isArray(this.state)) this.state = []; if (this.mode === 'user' && (Array.isArray(this.state) || !this.state)) this.state = {}; },
        normal() { return this.mode === 'role' ? [...(this.state || [])].sort() : this.state; },
        dirty() { return JSON.stringify(this.normal()) !== this.initial; },
        all() { return this.groups.flatMap((g) => g.modules.flatMap((m) => m.perms)); },
        keys() { return this.all().map((p) => p.key); },
        on(k) {
            if (this.mode === 'role') return (this.state || []).includes(k);
            const o = (this.state || {})[k];
            if (o && o.effect === 'deny') return false;
            if (o && o.effect === 'allow') return true;
            return !!this.inherited[k];
        },
        source(k) { const o = (this.state || {})[k]; return o ? o.effect : (this.inherited[k] ? 'role' : 'none'); },
        pill(k) {
            const s = this.source(k);
            if (s === 'role') return @js(__('from role')) + ' ' + this.inherited[k].join(', ');
            if (s === 'allow') return @js(__('granted to this user'));
            if (s === 'deny') return @js(__('denied for this user'));
            return @js(__('not allowed'));
        },
        visible(p) {
            const q = this.search.trim().toLowerCase();
            return (!q || (p.label + ' ' + p.key + ' ' + (p.description || '')).toLowerCase().includes(q)) && (!this.onlyOn || this.on(p.key));
        },
        count() { return this.keys().filter((k) => this.on(k)).length; },
        toggle(p, value) {
            if (value && p.sensitive && !this.on(p.key)) { this.pending = { p, value }; return; }
            this.apply(p.key, value);
        },
        confirmPending() { const { p, value } = this.pending; this.pending = null; this.mode === 'role' ? this.apply(p.key, value) : this.setOverride(p.key, value); },
        apply(k, v) { const s = new Set(this.state || []); v ? s.add(k) : s.delete(k); this.state = [...s]; },
        moduleState(m) { const n = m.perms.filter((p) => this.on(p.key)).length; return n === 0 ? 'none' : (n === m.perms.length ? 'all' : 'some'); },
        setModule(m, v) {
            if (v && m.perms.some((p) => p.sensitive && !this.on(p.key)) && !confirm(@js(__('This includes sensitive permissions. Enable them all?')))) return;
            m.perms.forEach((p) => this.apply(p.key, v));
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
            this.state = s;
        },
        setExpiry(k, date) { const s = { ...(this.state || {}) }; if (s[k]) { s[k] = { ...s[k], expires_at: date || null }; this.state = s; } },
    });
</script>
@endonce
<div x-data="permissionMatrix({ state: $wire.$entangle('{{ $getStatePath() }}'), mode: @js($mode), groups: @js($groups), inherited: @js($inherited ?? []), locked: @js($locked ?? false) })"
    class="grid gap-4" x-on:beforeunload.window="if (dirty()) { $event.preventDefault(); $event.returnValue = '' }">

    <template x-if="locked">
        <p class="rounded-xl border border-primary-300 bg-primary-50 p-4 font-semibold dark:bg-white/5">{{ __('All permissions. The Super admin role always has every permission and cannot be edited.') }}</p>
    </template>

    <div x-show="!locked" class="sticky top-16 z-10 flex flex-wrap items-center gap-2 rounded-xl border bg-white p-3 shadow-sm dark:bg-gray-900">
        <label class="sr-only" for="pm-search">{{ __('Search permissions') }}</label>
        <input id="pm-search" type="search" x-model="search" placeholder="{{ __('Search permissions') }}" class="fi-input min-w-48 grow rounded-lg border px-3 py-2 text-sm">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="onlyOn" class="rounded"> {{ __('Show only enabled') }}</label>
        <template x-if="mode === 'role'">
            <div class="flex flex-wrap gap-2">
                <button type="button" class="rounded-lg border px-3 py-1.5 text-sm font-semibold" @click="selectAll()">{{ __('Select all') }}</button>
                <button type="button" class="rounded-lg border px-3 py-1.5 text-sm font-semibold" @click="clearAll()">{{ __('Clear all') }}</button>
                <button type="button" class="rounded-lg border px-3 py-1.5 text-sm font-semibold" @click="readOnly()">{{ __('Read-only preset') }}</button>
            </div>
        </template>
        <p class="ms-auto text-sm font-semibold" aria-live="polite"><span x-text="count()"></span> {{ __('of') }} <span x-text="keys().length"></span> {{ __('permissions enabled') }}
            <span x-show="dirty()" class="ms-2 rounded-full bg-warning-100 px-2 py-0.5 text-xs text-warning-800">{{ __('Unsaved changes') }}</span></p>
    </div>

    <template x-for="g in groups" :key="g.group">
        <section x-show="!locked && g.modules.some(m => m.perms.some(p => visible(p)))" class="rounded-xl border bg-white dark:bg-gray-900">
            <h3 class="sticky top-[8.5rem] z-[5] rounded-t-xl border-b bg-gray-50 px-4 py-2 text-sm font-bold uppercase tracking-wide dark:bg-gray-800" x-text="g.group"></h3>
            <template x-for="m in g.modules" :key="m.label">
                <div x-show="m.perms.some(p => visible(p))" class="border-b p-4 last:border-b-0">
                    <div class="flex items-center justify-between gap-3">
                        <button type="button" class="flex items-center gap-2 font-semibold" @click="open[m.label] = !(open[m.label] ?? true)" :aria-expanded="(open[m.label] ?? true).toString()">
                            <span x-text="(open[m.label] ?? true) ? '▾' : '▸'" aria-hidden="true"></span><span x-text="m.label"></span>
                        </button>
                        <label x-show="mode === 'role'" class="flex items-center gap-2 text-sm">
                            <input type="checkbox" class="rounded" :checked="moduleState(m) === 'all'" :indeterminate="moduleState(m) === 'some'" @change="setModule(m, $event.target.checked)">
                            {{ __('All') }}
                        </label>
                    </div>
                    <ul x-show="open[m.label] ?? true" class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <template x-for="p in m.perms" :key="p.key">
                            <li x-show="visible(p)" class="flex items-start gap-3 rounded-lg border p-2.5" :class="on(p.key) ? 'border-primary-300 bg-primary-50/40 dark:bg-white/5' : ''">
                                <template x-if="mode === 'role'">
                                    <input type="checkbox" class="mt-1 rounded" :id="'pm-' + p.key" :checked="on(p.key)" @change="toggle(p, $event.target.checked); $event.target.checked = on(p.key)">
                                </template>
                                <div class="min-w-0 grow">
                                    <label :for="'pm-' + p.key" class="flex flex-wrap items-center gap-1.5 text-sm font-medium">
                                        <span x-text="p.label"></span>
                                        <span x-show="p.sensitive" class="rounded bg-danger-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-danger-700">{{ __('Sensitive') }}</span>
                                    </label>
                                    <p x-show="p.description" class="text-xs text-gray-500" x-text="p.description"></p>
                                    <p class="font-mono text-[10px] text-gray-400" x-text="p.key"></p>
                                    <template x-if="mode === 'user'">
                                        <div class="mt-2 flex flex-wrap items-center gap-2">
                                            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                                :class="{ 'bg-gray-100 text-gray-700': source(p.key) === 'role', 'bg-success-100 text-success-800': source(p.key) === 'allow', 'bg-danger-100 text-danger-800': source(p.key) === 'deny', 'bg-white text-gray-400 border': source(p.key) === 'none' }"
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
                                </div>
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

