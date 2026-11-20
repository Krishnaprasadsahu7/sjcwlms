@props(['action', 'method' => 'POST', 'files' => false, 'submit' => 'Save', 'cancel' => null])
<x-flash />
<form method="POST" action="{{ $action }}" @if($files) enctype="multipart/form-data" @endif class="card">
    @csrf
    @if (strtoupper($method) !== 'POST') @method($method) @endif
    <div class="space-y-6 p-6">
        {{ $slot }}
    </div>
    <div class="flex items-center justify-end gap-3 rounded-b-2xl border-t border-slate-100 bg-slate-50 px-6 py-4">
        @if ($cancel)<a href="{{ $cancel }}" class="btn-secondary">Cancel</a>@endif
        <x-primary-button>{{ $submit }}</x-primary-button>
    </div>
</form>
