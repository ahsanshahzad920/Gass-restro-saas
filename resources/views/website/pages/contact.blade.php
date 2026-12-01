@extends($theme->view('layouts.app'))

@section('content')
    @include('website.partials.page-header', ['title' => $pageTitle, 'lead' => __('Questions, events or feedback: we read every message.')])
    <div class="ws-container ws-section grid gap-8 pt-0 lg:grid-cols-[1.3fr_1fr]">
        <div class="ws-card p-6 sm:p-8">
            @if (session('contacted'))
                <p class="mb-4 rounded-lg bg-[var(--color-primary-soft)] p-4 text-[var(--color-on-primary-soft)]" role="status">{{ session('contacted') }}</p>
            @endif
            <form method="post" action="{{ route('tenant.site.contact.store') }}" class="grid gap-4 sm:grid-cols-2">
                <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
                <label class="grid gap-1"><span class="font-medium">{{ __('Name') }}</span><input type="text" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name" class="ws-input"></label>
                <label class="grid gap-1"><span class="font-medium">{{ __('Email') }}</span><input type="email" name="email" value="{{ old('email') }}" required maxlength="160" autocomplete="email" class="ws-input"></label>
                <label class="grid gap-1"><span class="font-medium">{{ __('Phone') }}</span><input type="tel" name="phone" value="{{ old('phone') }}" maxlength="32" autocomplete="tel" class="ws-input"></label>
                <label class="grid gap-1"><span class="font-medium">{{ __('Subject') }}</span><input type="text" name="subject" value="{{ old('subject') }}" maxlength="160" class="ws-input"></label>
                <label class="grid gap-1 sm:col-span-2"><span class="font-medium">{{ __('Message') }}</span><textarea name="message" rows="5" required maxlength="3000" class="ws-input">{{ old('message') }}</textarea></label>
                @if ($errors->any())<ul class="rounded-lg bg-red-50 p-3 text-sm text-red-800 sm:col-span-2" role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
                <button type="submit" class="ws-btn ws-btn-solid sm:col-span-2">{{ __('Send message') }}</button>
            </form>
        </div>
        <div class="grid content-start gap-4">
            @php($branch = $catalog->branch())
            <div class="ws-card grid gap-3 p-6">
                @if ($a = $website->setting('address', $site) ?? $branch?->address_line1)<p class="flex gap-2"><x-ui.icon name="map-pin" class="size-5 shrink-0" />{{ $a }}</p>@endif
                @if ($p = $website->setting('phone', $site) ?? $branch?->phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $p) }}" class="flex gap-2 hover:underline"><x-ui.icon name="phone" class="size-5 shrink-0" />{{ $p }}</a>@endif
                @if ($e = $website->setting('email', $site) ?? $branch?->email)<a href="mailto:{{ $e }}" class="flex gap-2 hover:underline"><x-ui.icon name="mail" class="size-5 shrink-0" />{{ $e }}</a>@endif
                @include('website.partials.socials')
            </div>
            @include('website.partials.map', ['class' => 'aspect-[4/3] w-full rounded-[var(--ws-radius)]'])
        </div>
    </div>
@endsection
