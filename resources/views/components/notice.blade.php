@if (session('notice'))
    <div role="status" class="mb-5 rounded-control border border-basil-300 bg-basil-50 px-4 py-3 font-medium text-basil-900">{{ session('notice') }}</div>
@endif
@if (session('status') && ! str_contains(session('status'), '-'))
    <div role="status" class="mb-5 rounded-control border border-basil-300 bg-basil-50 px-4 py-3 font-medium text-basil-900">{{ session('status') }}</div>
@endif
@foreach (['two_factor', 'status', 'invitation', 'role'] as $key)
    @error($key)
        <div role="alert" class="mb-5 rounded-control border border-beet-600 bg-beet-50 px-4 py-3 font-medium text-beet-800">{{ $message }}</div>
    @enderror
@endforeach
