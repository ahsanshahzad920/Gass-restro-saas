{{-- Social links from the site settings. Generic icons, no third-party logos. --}}
@php($icons = ['facebook' => 'thumbs-up', 'instagram' => 'camera', 'youtube' => 'play', 'tiktok' => 'music', 'x' => 'at-sign'])
@if ($links = array_filter((array) ($site->social_links ?? []), fn ($url) => is_string($url) && str_starts_with($url, 'https://')))
    <ul class="flex items-center gap-2" aria-label="{{ __('Social media') }}">
        @foreach ($links as $network => $url)
            <li><a href="{{ $url }}" target="_blank" rel="noopener" class="grid size-8 place-items-center rounded-full border border-current/30 hover:bg-white/10" aria-label="{{ ucfirst($network) }}"><x-ui.icon :name="$icons[$network] ?? 'globe'" class="size-4" /></a></li>
        @endforeach
    </ul>
@endif
