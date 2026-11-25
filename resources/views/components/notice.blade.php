@if (session('notice'))
    <div role="status" class="mb-5 rounded-control border border-primary bg-primary-soft px-4 py-3 font-medium text-on-primary-soft">{{ session('notice') }}</div>
@endif
@if (session('status') && ! str_contains(session('status'), '-'))
    <div role="status" class="mb-5 rounded-control border border-primary bg-primary-soft px-4 py-3 font-medium text-on-primary-soft">{{ session('status') }}</div>
@endif
@foreach (['two_factor', 'status', 'invitation', 'role'] as $key)
    @error($key)
        <div role="alert" class="mb-5 rounded-control border border-danger bg-danger-soft px-4 py-3 font-medium text-danger">{{ $message }}</div>
    @enderror
@endforeach
