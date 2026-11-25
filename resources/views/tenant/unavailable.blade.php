@use('App\Enums\TenantStatus')
<x-layouts.base :title="$tenant->name" :brand="$tenant->name">
    <x-slot:head><meta name="robots" content="noindex"></x-slot:head>
    <main id="main" class="mx-auto flex min-h-dvh max-w-lg flex-col justify-center px-5 py-10 text-center">
        <h1 class="text-4xl font-extrabold">{{ $tenant->name }}</h1>
        <p class="mt-4 text-lg text-ink-soft">{{ in_array($tenant->status, [TenantStatus::Pending, TenantStatus::PendingReview, TenantStatus::Rejected], true) ? __('We are opening soon. Please come back in a little while.') : __('This website is not available right now.') }}</p>
    </main>
</x-layouts.base>
