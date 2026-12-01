@extends($theme->view('layouts.app'))

@section('content')
    @foreach ($sections as $section)
        @include($theme->view('sections.'.$section['key']))
    @endforeach
@endsection
