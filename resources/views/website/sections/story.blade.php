@php($points = array_filter([$website->setting('story_1', $site), $website->setting('story_2', $site), $website->setting('story_3', $site)]))
<section class="ws-section ws-story ws-reveal" aria-labelledby="story-title">
    <div class="ws-container grid items-center gap-10 md:grid-cols-2">
        @include('website.partials.img', ['src' => \App\Models\SiteBlock::query()->shown('team')->with('media')->first()?->image() ?? \App\Models\GalleryImage::query()->with('media')->where('is_visible', true)->orderBy('sort')->first()?->image(), 'alt' => __('Our kitchen'), 'class' => 'ws-story-img'])
        <div>
            <p class="ws-eyebrow">{{ $website->heading('story', __('Our story'), 'subheading', $site) }}</p>
            <h2 id="story-title" class="ws-title mt-1">{{ $website->heading('story', $website->setting('story_title', $site) ?? __('Recipes we grew up with'), 'heading', $site) }}</h2>
            @if ($site->about)<p class="mt-4 opacity-85">{{ \Illuminate\Support\Str::limit((string) $site->about, 420) }}</p>@endif
            @if ($points !== [])
                <ul class="ws-values mt-8 grid gap-4">
                    @foreach ($points as $i => $point)
                        <li class="flex items-center gap-4"><span class="ws-value-icon" aria-hidden="true"><x-ui.icon :name="['heart-handshake', 'flame', 'badge-check'][$i % 3]" class="size-6" /></span><span class="font-semibold">{{ $point }}</span></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</section>
