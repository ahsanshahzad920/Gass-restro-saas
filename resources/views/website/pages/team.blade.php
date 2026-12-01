@extends($theme->view('layouts.app'))

@section('content')
    @include('website.partials.page-header', ['title' => $pageTitle])
    @include($theme->view('sections.team'))
    @if (\App\Models\SiteBlock::query()->shown('team')->doesntExist())
        <p class="ws-container ws-section opacity-75">{{ __('Our team page is coming soon.') }}</p>
    @endif
@endsection
