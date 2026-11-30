<div class="grid justify-items-center gap-3 text-center">
    <div class="rounded-2xl bg-white p-4" role="img" aria-label="{{ __('QR code for table :name', ['name' => $table->name]) }}">{!! $svg !!}</div>
    <p class="text-lg font-bold">{{ __('Table :name', ['name' => $table->name]) }}</p>
    <p class="break-all text-ink-soft"><bdi dir="ltr">{{ $url }}</bdi></p>
    <a class="btn btn-secondary" download="table-{{ \Illuminate\Support\Str::slug($table->name) }}.svg"
       href="data:image/svg+xml;base64,{{ base64_encode($svg) }}">{{ __('Download for printing') }}</a>
</div>
