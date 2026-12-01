@extends($theme->view('layouts.app'))

@section('content')
    @include('website.partials.page-header', ['title' => $pageTitle, 'lead' => __('Choose a time and we will confirm your table.')])
    <div class="ws-container ws-section grid gap-8 pt-0 lg:grid-cols-2">
        <div class="ws-card p-6 sm:p-8" id="book">@include('website.partials.reservation-form')</div>
        @include('website.partials.map', ['class' => 'min-h-80 h-full w-full rounded-[var(--ws-radius)]'])
    </div>
@endsection
