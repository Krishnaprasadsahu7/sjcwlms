{{-- The Preview tab of the Appearance editor: the saved draft on three real screens, in frames
     sized like a desktop, tablet or phone (scaled down to fit). A frame loads the first time its
     screen is shown; Reload fetches it again. Lives inside the editor's x-data (tab, dirty). --}}
@php
    $screens = ['dashboard' => 'Student dashboard', 'login' => 'Login page', 'course' => 'Course page'];
    $devices = [1280 => 'Desktop', 768 => 'Tablet', 375 => 'Phone'];
@endphp
<section id="panel-preview" role="tabpanel" aria-labelledby="tab-preview" x-show="tab === 'preview'" style="display: none"
         x-data="{
            screen: 'dashboard',
            width: 1280,
            height: 820,
            scale: 1,
            stamp: 0,
            seen: {},
            fit() { const w = this.$refs.stage.clientWidth; if (w > 0) this.scale = Math.min(1, w / this.width); },
         }"
         x-effect="if (tab === 'preview') { seen[screen] = true; width; $nextTick(() => fit()); }"
         @resize.window.debounce.100ms="fit()"
         class="card">
    <div class="card-head flex-wrap gap-3">
        <div class="inline-flex rounded-xl bg-slate-100 p-1" role="group" aria-label="Screen">
            @foreach ($screens as $key => $label)
                <button type="button" @click="screen = '{{ $key }}'" :aria-pressed="(screen === '{{ $key }}').toString()"
                        :class="screen === '{{ $key }}' ? 'bg-white text-ink shadow-card' : 'text-slate-500 hover:text-ink'"
                        class="rounded-lg px-3 py-1.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-primary/20">{{ $label }}</button>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex rounded-xl bg-slate-100 p-1" role="group" aria-label="Device width">
                @foreach ($devices as $px => $label)
                    <button type="button" @click="width = {{ $px }}" :aria-pressed="(width === {{ $px }}).toString()"
                            :class="width === {{ $px }} ? 'bg-white text-ink shadow-card' : 'text-slate-500 hover:text-ink'"
                            class="rounded-lg px-3 py-1.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-primary/20">{{ $label }} <span class="font-normal text-slate-400">{{ $px }}</span></button>
                @endforeach
            </div>
            <button type="button" class="btn-soft btn-sm" @click="stamp = Date.now()"><x-icon name="rotate" class="h-4 w-4" /> Reload</button>
        </div>
    </div>

    <div class="card-body space-y-4">
        <p class="text-sm text-slate-500">This is the saved draft with sample data. Nobody else sees it until you publish.</p>
        <p x-show="dirty" class="alert-warning" style="display: none"><x-icon name="clock" /><span>You have edits that are not saved. Save the draft to see them here.</span></p>

        <div x-ref="stage" class="overflow-hidden rounded-xl border border-slate-200 bg-slate-100">
            <div class="mx-auto" :style="{ width: (width * scale) + 'px', height: (height * scale) + 'px' }">
                @foreach ($screens as $key => $label)
                    <iframe x-show="screen === '{{ $key }}'" title="Preview: {{ $label }}"
                            data-src="{{ route('admin.appearance.preview', $key) }}"
                            :src="seen['{{ $key }}'] ? $el.dataset.src + '?r=' + stamp : 'about:blank'"
                            :style="{ width: width + 'px', height: height + 'px', transform: 'scale(' + scale + ')', transformOrigin: 'top left' }"
                            class="block max-w-none bg-white" @if (! $loop->first) style="display: none" @endif></iframe>
                @endforeach
            </div>
        </div>
    </div>
</section>
