{{-- The email as it is sent: subject, then the real HTML (mail layout, logo, colours, buttons) in a sandboxed iframe. --}}
<div x-data="{ view: 'html', width: 'desktop' }" class="grid gap-3">
    <p class="text-sm"><span class="font-semibold">{{ __('Subject') }}:</span> {{ $subject }}</p>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div role="tablist" class="inline-flex rounded-lg border p-0.5 text-sm">
            <button type="button" role="tab" :aria-selected="(view === 'html').toString()" @click="view = 'html'" class="rounded-md px-3 py-1 font-semibold" :class="view === 'html' ? 'bg-primary-600 text-white' : ''">{{ __('Email') }}</button>
            <button type="button" role="tab" :aria-selected="(view === 'text').toString()" @click="view = 'text'" class="rounded-md px-3 py-1 font-semibold" :class="view === 'text' ? 'bg-primary-600 text-white' : ''">{{ __('Plain text') }}</button>
        </div>
        <div x-show="view === 'html'" class="inline-flex rounded-lg border p-0.5 text-sm" role="group" aria-label="{{ __('Width') }}">
            <button type="button" @click="width = 'desktop'" :aria-pressed="(width === 'desktop').toString()" class="rounded-md px-3 py-1 font-semibold" :class="width === 'desktop' ? 'bg-gray-200 dark:bg-gray-700' : ''">{{ __('Desktop') }}</button>
            <button type="button" @click="width = 'mobile'" :aria-pressed="(width === 'mobile').toString()" class="rounded-md px-3 py-1 font-semibold" :class="width === 'mobile' ? 'bg-gray-200 dark:bg-gray-700' : ''">{{ __('Mobile') }}</button>
        </div>
    </div>
    <div x-show="view === 'html'" class="flex justify-center rounded-lg border bg-gray-100 p-3 dark:bg-gray-800">
        <iframe title="{{ $subject }}" sandbox srcdoc="{{ $html }}" class="h-[60vh] rounded-md border bg-white transition-all" :style="width === 'mobile' ? 'width: 375px' : 'width: 100%'"></iframe>
    </div>
    <pre x-show="view === 'text'" x-cloak class="max-h-[60vh] overflow-auto whitespace-pre-wrap break-words rounded-lg border bg-white p-4 text-sm dark:bg-gray-900">{{ $text }}</pre>
</div>
