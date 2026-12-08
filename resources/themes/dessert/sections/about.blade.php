{{-- About: heading, text, feature cards (Sections › About), a button, large photo on the right (900×1000). --}}
@php
    $image = $website->images('about_image', 'web', $site)[0] ?? null;
    $features = $website->features('about', [
        ['icon' => 'truck', 'title' => __('Online delivery'), 'text' => __('Order on our website and enjoy it at home.')],
        ['icon' => 'sparkles', 'title' => __('Fresh daily'), 'text' => __('Made in small batches every morning.')],
    ], $site);
@endphp
<section class="dz-section dz-doodle ws-reveal" aria-labelledby="about-title">
    <div class="ws-container dz-about">
        <div>
            @include('theme-dessert::partials.title', ['id' => 'about-title', 'kicker' => $website->heading('about', __('About us'), 'subheading', $site), 'text' => $website->heading('about', $website->copy('about_title', $site), 'heading', $site), 'center' => false])
            <p class="dz-lead">{{ $website->heading('about', $website->copy('about_text', $site), 'text', $site) }}</p>
            <ul class="dz-features">
                @foreach ($features as $f)
                    <li class="dz-feature"><span class="dz-feature-icon"><x-ui.icon :name="$f['icon']" class="size-6" /></span><span><strong>{{ $f['title'] }}</strong>@if ($f['text'])<span>{{ $f['text'] }}</span>@endif</span></li>
                @endforeach
            </ul>
            <a href="{{ $website->link('about', route('tenant.site.about'), 'link', $site) }}" class="dz-btn mt-8">{{ $website->heading('about', __('Read our story'), 'button', $site) }}</a>
        </div>
        <div class="dz-about-media">
            @if ($image)
                <img src="{{ $image['src'] }}" @if ($image['srcset']) srcset="{{ $image['srcset'] }}" sizes="(min-width: 1024px) 40vw, 90vw" @endif alt="{{ $image['alt'] ?: __('Inside :name', ['name' => tenant()->name]) }}" width="900" height="1000" loading="lazy" decoding="async">
            @else
                <span class="dz-placeholder" role="img" aria-label="{{ __('Photo coming soon') }}"></span>
            @endif
        </div>
    </div>
</section>
