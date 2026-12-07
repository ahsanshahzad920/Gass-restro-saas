@props(['title', 'wide' => false])
@php
    $nav = [['label' => __('Overview'), 'url' => route('panel.home', $tenant->slug), 'active' => request()->routeIs('panel.home')]];
    if ($tenant->status->allowsDashboard()) {
        if (auth()->user()->can('staff.manage')) {
            $nav[] = ['label' => __('Staff'), 'url' => url('manage/'.$tenant->slug.'/staff'), 'active' => request()->routeIs('panel.staff')];
        }
        if (auth()->user()->can('domains.manage')) {
            $nav[] = ['label' => __('Domains'), 'url' => route('panel.domains', $tenant->slug), 'active' => request()->routeIs('panel.domains')];
        }
    }
@endphp
<x-layouts.app :title="$title" :nav="$nav" :home="route('panel.home', $tenant->slug)" :wide="$wide">
    {{ $slot }}
</x-layouts.app>
