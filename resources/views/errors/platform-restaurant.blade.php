@extends('errors::minimal')

@section('title', __('Platform admin'))
@section('code', '')
@section('message')
    <div style="max-width:32rem;margin-inline:auto;text-align:center">
        <h1 style="font-size:1.5rem;font-weight:700;margin-bottom:.5rem">{{ __('You are signed in as platform admin') }}</h1>
        <p style="color:#6b7280;margin-bottom:1.5rem">
            {{ __('The back office for :name belongs to its owner. To see it, view the restaurant as its owner — everything you do is logged under your name.', ['name' => $tenant->name]) }}
        </p>
        <a href="{{ $impersonateUrl }}"
           style="display:inline-flex;align-items:center;gap:.5rem;padding:.7rem 1.25rem;border-radius:.6rem;background:#111827;color:#fff;font-weight:600;text-decoration:none">
            {{ __('View :name as its owner', ['name' => $tenant->name]) }}
        </a>
        <p style="margin-top:1rem">
            <a href="{{ url('/admin') }}" style="color:#6b7280;text-decoration:underline">{{ __('Back to the platform dashboard') }}</a>
        </p>
    </div>
@endsection
