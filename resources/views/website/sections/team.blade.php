@php($team = \App\Models\SiteBlock::query()->shown('team')->with('media')->limit(8)->get())
@if ($team->isNotEmpty())
    <section class="ws-section ws-team" aria-labelledby="team-title">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'team', 'eyebrow' => __('Our team'), 'title' => __('Meet the people behind the food'), 'center' => true])
            <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($team as $member)
                    <li class="ws-card text-center">
                        @include('website.partials.img', ['src' => $member->image(), 'alt' => $member->title, 'class' => 'aspect-[4/5] w-full object-cover'])
                        <div class="p-5"><h3 class="text-xl font-bold">{{ $member->title }}</h3>@if ($member->subtitle)<p class="ws-eyebrow mt-1 normal-case">{{ $member->subtitle }}</p>@endif</div>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
