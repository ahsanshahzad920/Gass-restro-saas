<x-layouts.styleguide title="Menu and branding" :page="$page">
    <style>{!! $theme->css('.site') !!}</style>
    <x-sg id="branding" title="A restaurant's own colours" note="Public sites only. Pick any two colours: the shades and text colours are worked out, and anything unreadable is adjusted. Dashboards never change.">
        <form method="GET" class="panel flex flex-wrap items-end gap-5 p-6" id="branding-form">
            <x-ui.select label="Template tokens" name="preset" :options="['default' => 'Default', 'slate' => 'Slate']" :value="$preset" />
            <x-ui.input label="Main colour" name="primary" :value="ltrim($theme->tokens['--color-primary'], '#')" prefix="#" dir="ltr" maxlength="6" />
            <x-ui.input label="Accent colour" name="accent" :value="ltrim($theme->tokens['--color-accent'], '#')" prefix="#" dir="ltr" maxlength="6" />
            <x-ui.button type="submit" class="min-h-12">Apply</x-ui.button>
        </form>
        <div class="sg-row mt-4" data-brands>@foreach (['c8102e' => 'Red', 'ffe600' => 'Yellow', '00a0df' => 'Sky', 'f4c2c2' => 'Blush', '111111' => 'Black', '6f263d' => 'Wine'] as $hex => $name)<a class="btn btn-quiet btn-small" href="{{ route('styleguide', ['page' => 'menu', 'primary' => $hex, 'accent' => 'ffc72c']) }}"><span class="size-4 rounded-full border border-line-strong" style="background: #{{ $hex }}"></span>{{ $name }}</a>@endforeach</div>
        @foreach ($theme->adjustments as $name => $change)<x-ui.alert tone="accent" class="mt-4"><span class="flex flex-wrap items-center gap-2">{{ ucfirst($name) }} <span class="size-5 rounded border border-line-strong" style="background: {{ $change['requested'] }}"></span><code dir="ltr">{{ $change['requested'] }}</code> is hard to read, so we use <span class="size-5 rounded border border-line-strong" style="background: {{ $change['used'] }}"></span><code dir="ltr">{{ $change['used'] }}</code></span></x-ui.alert>@endforeach
        <div class="site mt-6 rounded-card bg-paper p-6 text-ink" data-theme="light" style="font-family: var(--font-sans)">
            <p class="font-display text-3xl font-extrabold" style="font-family: var(--font-display)">Open until late</p><p class="mt-1 text-ink-soft">Order ahead, or <a href="#branding" class="link">book a table</a>.</p>
            <div class="sg-row mt-4"><x-ui.button>Order now</x-ui.button><x-ui.button variant="accent">See the menu</x-ui.button><x-ui.chip tone="primary" shape="dot">Open</x-ui.chip><x-ui.chip tone="accent" shape="half">Busy</x-ui.chip></div>
            <div class="mt-5 flex h-10 overflow-hidden rounded-xl" dir="ltr" aria-hidden="true">@foreach (\App\Support\Design\ColorScale::generate($theme->tokens['--color-primary']) as $hex)<span class="grow" style="background: {{ $hex }}"></span>@endforeach</div>
        </div>
    </x-sg>
    <div class="site -mx-4 mt-16 rounded-card bg-paper px-4 py-10 text-ink sm:-mx-8 sm:px-8" data-theme="light" style="font-family: var(--font-sans)">
        <x-sg id="plates" title="Plate card" note="Any photo, cropped to a circle around the part that matters. Without a photo there is no plate.">
            <div class="sg-cards">
                <x-menu.card id="m1" name="Charcoal lime chicken" description="Off the coals, green chilli butter, charred lime and warm flatbread." :money="$usd" :sizes="['For one' => 1650, 'To share' => 2900]" :photo="$photos['grill']" :tags="['Halal']" :spice="2" :extras="$extras" />
                <x-menu.card id="m2" name="Double cheeseburger" description="Two patties, pickles and house sauce." :money="$aud" :sizes="['Regular' => 2450]" :photo="$photos['burger']" />
                <x-menu.card id="m3" name="Dark chocolate cake" description="Tall photo, food at the bottom." :money="$pkr" :sizes="['Slice' => 95000, 'Whole cake' => 1250000]" :photo="$photos['cake']" />
                <x-menu.card id="m4" name="Summer salad" description="A photo of only 140 pixels." :money="$kwd" :sizes="['Bowl' => 2750]" :photo="$photos['tiny']" :tags="['Vegetarian']" />
                <x-menu.card id="m5" name="Mint lemonade" description="No photo. The card closes up cleanly." :money="$usd" :sizes="['Glass' => 450, 'Jug' => 1400]" />
                <x-menu.card id="m6" name="Saffron rice" description="The photo failed to load, so the plate is gone too." :money="$usd" :sizes="['Plate' => 1150]" :photo="$photos['broken']" />
            </div>
        </x-sg>
        <x-sg id="photos" title="Photo card" note="For templates that prefer no plate. Small photos are not stretched.">
            <div class="sg-cards">
                <x-menu.card id="p1" style="photo" name="Leaf rice and fried fish" :money="$pkr" :sizes="['For one' => 180000]" :photo="$photos['rice']" :spice="1" />
                <x-menu.card id="p2" style="photo" name="Dark chocolate cake" :money="$usd" :sizes="['Slice' => 750]" :photo="$photos['cake']" />
                <x-menu.card id="p3" style="photo" name="Summer salad" :money="$usd" :sizes="['Bowl' => 950]" :photo="$photos['tiny']" />
                <x-menu.card id="p4" style="photo" name="Double cheeseburger" description="Back tomorrow at noon." :money="$aud" :sizes="['Regular' => 2450]" :photo="$photos['burger']" sold />
            </div>
        </x-sg>
        <x-sg id="long" title="Long content">
            <div class="sg-cards">
                <x-menu.card id="l1" name="Grandmother's twelve-hour slow-braised lamb shoulder with burnt onion, pomegranate molasses and seven-spice flatbread" description="Supercalifragilistic-unbreakable-ingredient-name-without-any-spaces-at-all, followed by a perfectly ordinary sentence about dinner." :money="$pkr" :sizes="['For one' => 1250000, 'For the whole extended family, with leftovers' => 9875000]" :photo="$photos['grill']" :tags="['Halal', 'Contains nuts', 'Gluten free on request']" :spice="3" :extras="$extras" />
                <div lang="ur" dir="rtl" class="contents"><x-menu.card id="l2" name="دھیمی آنچ پر بارہ گھنٹے پکا ہوا دیسی مرغ کا خاص شاہی قورمہ، بھنی ہوئی پیاز اور خستہ روغنی نان کے ساتھ" description="ہمارے باورچی خانے کی سب سے پرانی ترکیب، جو تین نسلوں سے اسی طرح تیار کی جا رہی ہے اور آج بھی مٹی کی ہانڈی میں پکتی ہے۔" :money="$pkr" :sizes="['ایک فرد کے لیے' => 1250000, 'پورے خاندان کے لیے' => 4800000]" :photo="$photos['rice']" :spice="2" :extras="['تازہ دہی اور پودینے کی چٹنی' => 15000, 'اضافی روغنی نان' => 12000]" /></div>
                <x-menu.card id="l3" style="photo" name="Grandmother's twelve-hour slow-braised lamb shoulder with burnt onion and pomegranate" :money="$aud" :sizes="['Banquet for forty guests' => 1250000]" :photo="$photos['rice']" />
                <x-menu.card id="l4" name="Wagyu" :money="$usd" :sizes="['Whole' => 99999999]" :photo="$photos['burger']" />
            </div>
        </x-sg>
    </div>
    <x-sg id="focal" title="Focal point editor" note="Part of the media editor. Both crops follow at once.">
        <div class="panel p-6"><x-media.focal-editor :src="$photos['burger']['src']" alt="Cheeseburger with lettuce and fries" :focal="$photos['burger']['focal']" /></div>
    </x-sg>
</x-layouts.styleguide>
