{{-- Hero media: the WebP image is always there (LCP, low-end phones, reduced motion, no WebGL); the 3D
     scene replaces it only when enabled and the device can take it (resources/js/three/scene-loader.js). --}}
@php
    $heroImage = $site->getFirstMediaUrl('hero', 'web') ?: (($website->galleryHero('web')['src'] ?? null) ?: $catalog->featured(1)->first()?->photoUrl());
    $use3d = $website->flag('enable_3d', true, $site) && $website->setting('hero_media', $site) !== 'image';
@endphp
<div class="ws-scene {{ $class ?? '' }}" data-scene="{{ $scene }}" data-enabled="{{ $use3d ? '1' : '0' }}">
    @include('website.partials.img', ['src' => $heroImage, 'alt' => $alt ?? tenant()->name, 'class' => 'ws-scene-img', 'eager' => true, 'w' => 900, 'h' => 900])
</div>
