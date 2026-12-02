<x-landing.layout :title="$page->title" :settings="$settings" :pages="$pages" :footer="$sections->get('footer')">
    <article class="lp-section">
        <div class="lp-container max-w-3xl">
            <h1 class="text-4xl font-extrabold leading-tight">{{ $page->title }}</h1>
            <div class="lp-prose mt-8">{!! \Illuminate\Support\Str::markdown((string) $page->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>

            @if ($page->slug === 'contact')
                @if ($email = $settings->get('platform.support_email'))
                    <p class="mt-4 text-lg">{{ __('Email our support team at') }} <a class="font-bold text-tomato-700 underline" href="mailto:{{ $email }}">{{ $email }}</a>{{ __(', or use the form below.') }}</p>
                @endif

                @if (session('contact_sent'))
                    <p class="mt-8 rounded-2xl border border-basil/30 bg-white p-5 font-semibold text-basil" role="status">{{ __('Thank you. We got your message and will reply soon.') }}</p>
                @else
                    <form method="POST" action="{{ route('contact.store') }}" class="lp-card mt-8 grid gap-4 p-6 sm:grid-cols-2" x-data="{ type: '{{ old('type', request('type') === 'demo' ? 'demo' : 'contact') }}' }">
                        @csrf
                        <fieldset class="sm:col-span-2">
                            <legend class="mb-2 font-semibold">{{ __('What can we help with?') }}</legend>
                            <div class="lp-toggle">
                                <label class="cursor-pointer"><input type="radio" name="type" value="contact" x-model="type" class="sr-only"><span class="block rounded-full px-4 py-2 font-bold" :class="type === 'contact' ? 'bg-ink text-white' : 'text-ink-soft'">{{ __('A question') }}</span></label>
                                <label class="cursor-pointer"><input type="radio" name="type" value="demo" x-model="type" class="sr-only"><span class="block rounded-full px-4 py-2 font-bold" :class="type === 'demo' ? 'bg-ink text-white' : 'text-ink-soft'">{{ __('Book a demo') }}</span></label>
                            </div>
                        </fieldset>
                        <label class="grid gap-1.5 font-semibold">{{ __('Your name') }}<input name="name" value="{{ old('name') }}" required maxlength="120" class="lp-input" autocomplete="name"></label>
                        <label class="grid gap-1.5 font-semibold">{{ __('Email') }}<input type="email" name="email" value="{{ old('email') }}" required class="lp-input" autocomplete="email"></label>
                        <label class="grid gap-1.5 font-semibold">{{ __('Phone (optional)') }}<input type="tel" name="phone" value="{{ old('phone') }}" maxlength="40" class="lp-input" autocomplete="tel"></label>
                        <label class="grid gap-1.5 font-semibold">{{ __('Restaurant (optional)') }}<input name="restaurant" value="{{ old('restaurant') }}" maxlength="120" class="lp-input"></label>
                        <label class="grid gap-1.5 font-semibold sm:col-span-2">{{ __('Message') }}<textarea name="message" rows="5" maxlength="3000" class="lp-input">{{ old('message') }}</textarea></label>
                        <input type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">
                        @if ($site = \App\Support\Turnstile::siteKey())
                            <div class="cf-turnstile sm:col-span-2" data-sitekey="{{ $site }}"></div>
                            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
                        @endif
                        @if ($errors->any())<p class="text-sm font-medium text-tomato-700 sm:col-span-2" role="alert">{{ $errors->first() }}</p>@endif
                        <div class="sm:col-span-2"><button type="submit" class="lp-btn lp-btn-primary">{{ __('Send') }} →</button></div>
                    </form>
                @endif
            @endif
        </div>
    </article>
</x-landing.layout>
