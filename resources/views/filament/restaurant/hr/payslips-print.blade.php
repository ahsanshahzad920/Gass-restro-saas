{{-- All payslips in a run, stacked for printing (browser print → PDF). --}}
<div class="grid gap-8">
    @forelse ($payslips as $payslip)
        <div class="break-after-page">
            @include('filament.restaurant.hr.payslip', ['payslip' => $payslip])
        </div>
    @empty
        <p class="text-gray-500">{{ __('No payslips to print.') }}</p>
    @endforelse
</div>
