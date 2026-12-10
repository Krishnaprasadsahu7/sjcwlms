{{-- One uploadable image. $kind: upload kind; $key: key in Alpine images; $name: form field; $value: saved file; $label, $hint. --}}
<div class="rounded-xl border border-slate-200 p-4">
    <p class="form-label">{{ $label }}</p>
    <div class="mt-2 space-y-3">
        <div class="flex h-16 w-full items-center justify-center overflow-hidden rounded-lg {{ $kind === 'logo_dark' ? 'bg-slate-800' : 'bg-slate-50' }} ring-1 ring-slate-200">
            <img x-show="images.{{ $key }}" :src="url(images.{{ $key }})" alt="" class="max-h-14 max-w-[90%] object-contain" @if (! $value) style="display: none" @endif
                 @if ($value) src="{{ route('branding.show', $value) }}" @endif>
            <span x-show="! images.{{ $key }}" class="text-xs text-slate-400" @if ($value) style="display: none" @endif>None</span>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <label class="btn-secondary btn-sm cursor-pointer">
                <x-icon name="upload" class="h-4 w-4" />
                <span x-text="uploading === '{{ $kind }}' ? 'Uploading…' : 'Upload'">Upload</span>
                <input type="file" accept="image/png,image/jpeg" class="sr-only" @change="upload('{{ $kind }}', $event)" :disabled="uploading !== null">
            </label>
            <button type="button" x-show="images.{{ $key }}" @click="removeImage('{{ $kind }}')" class="link-danger text-sm" @if (! $value) style="display: none" @endif>Remove</button>
        </div>
    </div>
    <p class="form-hint">{{ $hint }}</p>
    <input type="hidden" name="{{ $name }}" value="{{ $value }}" :value="images.{{ $key }} || ''">
</div>
