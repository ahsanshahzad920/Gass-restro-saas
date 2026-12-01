{{-- Floating WhatsApp, back to top, the cookie banner (essential only by default) and opt-in analytics. --}}
@if ($whatsapp = preg_replace('/\D+/', '', (string) $website->setting('whatsapp', $site)))
    <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener" class="ws-fab ws-whatsapp" aria-label="{{ __('Chat on WhatsApp') }}"><x-ui.icon name="message-circle" class="size-6" /></a>
@endif

<button type="button" x-data="wsBackTop()" x-show="shown" x-cloak x-transition.opacity @click="up()" class="ws-fab ws-backtop" aria-label="{{ __('Back to top') }}"><x-ui.icon name="arrow-up" class="size-5" /></button>

<div x-data="wsCookies()" x-show="open" x-cloak class="ws-cookie" role="region" aria-label="{{ __('Cookies') }}">
    <p>{{ __('Essential cookies only, unless you allow analytics.') }}</p>
    <div class="ws-cookie-actions">
        <button type="button" class="ws-cookie-btn is-primary" @click="choose('all')">{{ __('Accept all') }}</button>
        <button type="button" class="ws-cookie-btn" @click="choose('essential')">{{ __('Essential only') }}</button>
    </div>
</div>

@if ($analytics = $website->setting('analytics_id', $site))
    <script>
        (() => {
            const id = @js($analytics);
            const load = () => {
                if (window.wsAnalytics || !/^[A-Z0-9-]{4,24}$/i.test(id)) return;
                window.wsAnalytics = true;
                const s = document.createElement('script');
                s.async = true;
                s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
                document.head.appendChild(s);
                window.dataLayer = window.dataLayer || [];
                window.gtag = function () { dataLayer.push(arguments); };
                gtag('js', new Date());
                gtag('config', id, { anonymize_ip: true });
            };
            try { if (localStorage.getItem('ws-cookies') === 'all') load(); } catch {}
            addEventListener('ws-cookies', (e) => e.detail === 'all' && load());
        })();
    </script>
@endif
@livewireScripts
