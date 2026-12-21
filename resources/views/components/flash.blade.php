@if (session('status'))
    {{-- A 'warning' status_tone is for refusals; anything else keeps the success look. --}}
    @php($warning = session('status_tone') === 'warning')
    <div {{ $attributes->merge(['class' => ($warning ? 'alert-warning' : 'alert-success').' mb-6']) }} role="status">
        <x-icon :name="$warning ? 'clock' : 'check-circle'" />
        <span>{{ session('status') }}</span>
    </div>
@endif
@if (session('warning'))
    <div class="alert-warning mb-6" role="status"><x-icon name="clock" /><span>{{ session('warning') }}</span></div>
@endif
@if ($errors->any())
    <div class="alert-danger mb-6" role="alert">
        <ul class="list-disc space-y-0.5 ps-4">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif
