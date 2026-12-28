@php($l = $lesson ?? null)
<div>
    <label class="form-label" for="title">Title</label>
    <input id="title" name="title" value="{{ old('title', $l?->title) }}" required maxlength="150" class="form-input" placeholder="e.g. Introduction to dosage forms">
</div>

<div>
    {{-- The hidden 0 tells an unticked box from a form without the field. --}}
    <input type="hidden" name="is_preview" value="0">
    <label class="flex items-start gap-2 text-sm text-slate-700">
        <input type="checkbox" name="is_preview" value="1" class="form-check" @checked(old('is_preview', $l ? $l->is_preview : ! $course->lessons()->exists()))>
        <span>Free preview — anyone can watch this lesson before logging in</span>
    </label>
    <p class="form-hint">Only the video is shown to visitors, never the notes.</p>
</div>

<div x-data="lessonVideo({ url: @js(old('youtube_url', $l?->youtube_video_id ? 'https://youtu.be/'.$l->youtube_video_id : '')), duration: @js(old('video_duration_seconds', $l?->video_duration_seconds)), videoId: @js($l?->youtube_video_id) })"
     x-effect="syncSubmit()" class="space-y-3">
    <div>
        <label class="form-label" for="youtube_url">YouTube video link</label>
        <input id="youtube_url" name="youtube_url" type="text" x-model="url" x-on:input="onInput()" maxlength="500" class="form-input" placeholder="https://youtu.be/...">
        <p class="form-hint">Optional. youtube.com/watch, youtu.be and shorts links work. Leave empty for a text-only lesson.</p>
        <p x-show="error" x-text="error" x-cloak class="mt-1 text-sm text-rose-600"></p>
    </div>
    <input type="hidden" name="video_duration_seconds" :value="duration">
    <div x-show="videoId" x-cloak class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div x-ref="player" class="aspect-video w-full max-w-xs overflow-hidden rounded-xl bg-slate-100 ring-1 ring-slate-200 [&_iframe]:h-full [&_iframe]:w-full"></div>
        <p class="text-sm text-slate-600">
            <span x-show="loading">Reading the video length...</span>
            <span x-show="!loading && duration" class="inline-flex items-center gap-1.5"><x-icon name="clock" class="h-4 w-4" /> Length <strong x-text="lengthLabel"></strong></span>
        </p>
    </div>
</div>

<div>
    <label class="form-label" for="notes_text">Notes</label>
    <textarea id="notes_text" name="notes_text" rows="10" maxlength="50000" class="form-input font-mono text-sm" placeholder="Write notes in Markdown">{{ old('notes_text', $l?->notes_text) }}</textarea>
    <p class="form-hint">Markdown is supported (headings, lists, bold, links).</p>
</div>

<div>
    <label class="form-label" for="notes_pdf">Notes PDF</label>
    @if ($l?->notes_pdf_path)
        <label class="mt-2 flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="remove_pdf" value="1" class="form-check" @checked(old('remove_pdf'))>
            Remove the current PDF
        </label>
    @endif
    <div class="mt-2"><input id="notes_pdf" type="file" name="notes_pdf" accept="application/pdf"></div>
    <p class="form-hint">PDF only, up to 20 MB. {{ $l?->notes_pdf_path ? 'Uploading a new file replaces the current one.' : '' }}</p>
</div>
