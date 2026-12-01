@php($photos = \App\Models\GalleryImage::query()->with('media')->where('is_visible', true)->orderBy('sort')->limit(6)->get())
@if ($photos->isNotEmpty())
    <section class="ws-section ws-social ws-reveal" aria-labelledby="social_wall-title">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'social_wall', 'eyebrow' => __('Sweet moments'), 'title' => ($handle = $website->setting('instagram', $site)) ? __('Tag us :handle', ['handle' => '@'.ltrim($handle, '@')]) : __('From our guests'), 'center' => true])
            <ul class="grid grid-cols-2 gap-3 md:grid-cols-3">
                @foreach ($photos as $photo)<li>@include('website.partials.img', ['src' => $photo->image('thumb'), 'alt' => (string) $photo->caption ?: __('Photo from our shop'), 'class' => 'aspect-square w-full rounded-[var(--ws-radius-lg)] object-cover', 'w' => 480, 'h' => 480])</li>@endforeach
            </ul>
        </div>
    </section>
@endif
