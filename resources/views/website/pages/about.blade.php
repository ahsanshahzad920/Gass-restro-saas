@extends($theme->view('layouts.app'))

@section('content')
    @include('website.partials.page-header', ['title' => $pageTitle, 'lead' => $site->tagline])
    @include($theme->view('sections.about'))
    @include($theme->view('sections.team'))
    @include($theme->view('sections.testimonials'))
@endsection
