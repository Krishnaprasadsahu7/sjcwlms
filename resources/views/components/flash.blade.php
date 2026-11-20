@if (session('status'))
    <div {{ $attributes->merge(['class' => 'alert-success mb-6']) }} role="status">
        <x-icon name="check-circle" />
        <span>{{ session('status') }}</span>
    </div>
@endif
@if ($errors->any())
    <div class="alert-danger mb-6" role="alert">
        <ul class="list-disc space-y-0.5 ps-4">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif
