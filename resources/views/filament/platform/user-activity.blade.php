{{-- Activity tab: what this person did and what was done to their account (last 100 audit entries). --}}
@php
    $u = $this->getRecord();
    $rows = \App\Models\Activity::query()->with('causer')
        ->where(fn ($q) => $q->where(fn ($c) => $c->where('causer_type', $u->getMorphClass())->where('causer_id', $u->id))->orWhere(fn ($s) => $s->where('subject_type', $u->getMorphClass())->where('subject_id', $u->id)))
        ->latest('id')->limit(100)->get();
@endphp
<ul class="divide-y rounded-xl border text-sm">
    @forelse ($rows as $a)
        <li class="p-3"><span class="text-gray-500">{{ $a->created_at?->toDayDateTimeString() }}</span> · <strong>{{ $a->causer?->name ?? __('System') }}</strong> · {{ $a->description }}</li>
    @empty
        <li class="p-3 text-gray-500">{{ __('No activity yet.') }}</li>
    @endforelse
</ul>
