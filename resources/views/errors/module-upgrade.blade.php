@extends('errors.minimal')

@section('code', '403')
@section('title', __(':module is not in your plan', ['module' => $label]))
@section('message', __(':module is not in your plan', ['module' => $label]))
@section('detail', $billing ? __('Upgrade your plan to switch it on. Nothing you have set up is lost.') : __('Ask the restaurant owner to upgrade the plan to use it.'))
@if ($billing)
    @section('action')<a href="{{ $billing }}" class="btn btn-primary">{{ __('See plans') }}</a>@endsection
@endif
