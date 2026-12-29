{{--
    Certificate designer (UI spec section 2). State and behaviour: resources/js/certificate-designer.js.
    The canvas mirrors resources/views/components/certificate-canvas.blade.php. All element text is
    rendered with x-text; image URLs are route URLs from the controller, never storage paths.
--}}
@php
    $types = [
        'text' => ['text', 'Static text'],
        'field' => ['variable', 'Field'],
        'sentence' => ['paragraph', 'Sentence'],
        'image' => ['photo', 'Image'],
        'signature' => ['pen', 'Signature'],
        'qr' => ['qr', 'QR code'],
    ];
    $typeLabels = array_map(fn ($t) => $t[1], $types);
    $fonts = ['sans' => 'Sans', 'serif' => 'Serif', 'script' => 'Script', 'devanagari' => 'Hindi (Devanagari)'];
    $backUrl = route('admin.templates.index', auth()->user()->isSuperAdmin() ? ['department_id' => $template->department_id] : []);
    $focus = 'focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-primary/20';
    $addBtn = 'flex w-full items-center gap-3 rounded-lg px-2 py-1.5 text-sm font-medium text-slate-700 transition hover:bg-primary/5 hover:text-primary disabled:cursor-not-allowed disabled:opacity-50 '.$focus;
    $segment = 'inline-flex items-center justify-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-semibold transition '.$focus;
    $segOn = 'bg-white text-ink shadow-card';
    $segOff = 'text-slate-500 hover:text-ink';
    $spinner = '<svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"></path></svg>';
@endphp
<x-app-layout wide>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Certificates', 'Templates', $template->name]" /></x-slot>

    <div class="space-y-6" x-data="certificateDesigner(@js($state, JSON_UNESCAPED_SLASHES))" @keydown.window="onKey($event)">
        <x-flash class="!mb-0" />

        {{-- Below lg: the designer needs a larger screen. --}}
        <div class="card lg:hidden">
            <div class="card-body flex flex-col items-center gap-4 text-center">
                <span class="tile-sky h-12 w-12"><x-icon name="monitor" class="h-6 w-6" /></span>
                <div>
                    <h1 class="section-title">{{ $template->name }}</h1>
                    <p class="mt-1 text-sm text-slate-500">The certificate designer needs a larger screen (at least 1024 px wide). Open it on a laptop or desktop.</p>
                </div>
                <button type="button" class="btn-secondary" @click="preview()" :disabled="previewing">
                    <span x-show="previewing" style="display: none">{!! $spinner !!}</span>
                    <x-icon name="eye" class="h-4 w-4" x-show="!previewing" />
                    <span x-text="previewing ? 'Rendering…' : 'Preview PDF'">Preview PDF</span>
                </button>
                <p x-show="errors.length" style="display: none" class="text-sm font-medium text-danger" role="alert" x-text="errors[0]"></p>
            </div>
        </div>

        <div class="hidden space-y-4 lg:block">
            {{-- Toolbar --}}
            <div class="card sticky top-[72px] z-30 flex flex-wrap items-center gap-3 p-3">
                <div class="flex min-w-0 items-center gap-3">
                    <a href="{{ $backUrl }}" class="btn-secondary btn-sm px-2" title="Back to templates">
                        <x-icon name="arrow-left" class="h-4 w-4" /><span class="sr-only">Back to templates</span>
                    </a>
                    <div class="min-w-0">
                        <h1 class="max-w-[16rem] truncate font-display text-base font-semibold text-ink" title="{{ $template->name }}">{{ $template->name }}</h1>
                        <p class="max-w-[16rem] truncate text-xs text-slate-500">{{ $template->department->name }}</p>
                    </div>
                </div>

                <span class="h-8 w-px bg-slate-200" aria-hidden="true"></span>

                <div class="flex items-center gap-2">
                    <label for="page-size" class="sr-only">Page size</label>
                    <select id="page-size" class="form-input !mt-0 w-auto py-1.5" :value="pageSize" @change="setPage($event.target.value, orientation)">
                        <option value="A4" @selected($state['pageSize'] === 'A4')>A4</option>
                        <option value="Letter" @selected($state['pageSize'] === 'Letter')>Letter</option>
                    </select>
                    <div class="inline-flex rounded-lg bg-slate-100 p-1" role="group" aria-label="Orientation">
                        <button type="button" class="{{ $segment }}" :class="orientation === 'landscape' ? '{{ $segOn }}' : '{{ $segOff }}'"
                                :aria-pressed="orientation === 'landscape'" @click="setPage(pageSize, 'landscape')" title="Landscape">
                            <x-icon name="landscape" class="h-4 w-4" /><span class="sr-only">Landscape</span>
                        </button>
                        <button type="button" class="{{ $segment }}" :class="orientation === 'portrait' ? '{{ $segOn }}' : '{{ $segOff }}'"
                                :aria-pressed="orientation === 'portrait'" @click="setPage(pageSize, 'portrait')" title="Portrait">
                            <x-icon name="portrait" class="h-4 w-4" /><span class="sr-only">Portrait</span>
                        </button>
                    </div>
                </div>

                {{-- Background: upload, replace or remove --}}
                <div class="flex items-center">
                    <template x-if="backgroundUrl">
                        <span class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white p-1 pe-1.5">
                            <img :src="backgroundUrl" alt="" class="h-7 w-10 rounded object-cover ring-1 ring-slate-200">
                            <label class="cursor-pointer rounded text-xs font-semibold text-slate-700 hover:text-primary focus-within:ring-4 focus-within:ring-primary/20" title="Replace the background">
                                <span x-show="uploading !== 'background'">Background</span>
                                <span x-show="uploading === 'background'" class="inline-flex items-center gap-1">{!! $spinner !!} Uploading…</span>
                                <input type="file" accept="image/png,image/jpeg" class="sr-only" @change="uploadBackground($event.target)" :disabled="uploading">
                            </label>
                            <button type="button" class="rounded p-0.5 text-slate-400 hover:bg-danger/10 hover:text-danger {{ $focus }}" @click="backgroundAssetId = null" title="Remove the background">
                                <x-icon name="x" class="h-4 w-4" /><span class="sr-only">Remove the background</span>
                            </button>
                        </span>
                    </template>
                    <template x-if="!backgroundUrl">
                        <label class="btn-secondary btn-sm cursor-pointer focus-within:ring-4 focus-within:ring-primary/20">
                            <span x-show="uploading === 'background'">{!! $spinner !!}</span>
                            <x-icon name="upload" class="h-4 w-4" x-show="uploading !== 'background'" />
                            <span x-text="uploading === 'background' ? 'Uploading…' : 'Background'">Background</span>
                            <input type="file" accept="image/png,image/jpeg" class="sr-only" @change="uploadBackground($event.target)" :disabled="uploading">
                        </label>
                    </template>
                </div>

                <div class="ms-auto flex flex-wrap items-center gap-2">
                    <span x-show="dirty" style="display: none" class="badge-warning"><x-icon name="clock" class="h-4 w-4" /> Unsaved changes</span>
                    <span x-show="!dirty" class="badge-success"><x-icon name="check" class="h-4 w-4" /> <span>Saved v<span x-text="version">{{ $state['version'] }}</span></span></span>

                    {{-- Version history --}}
                    <div class="relative" @click.outside="historyOpen = false" @keydown.escape.stop="historyOpen = false">
                        <button type="button" class="btn-secondary btn-sm" @click="historyOpen = !historyOpen" :aria-expanded="historyOpen" aria-haspopup="true">
                            <x-icon name="clock" class="h-4 w-4" /> History <x-icon name="chevron-down" class="h-3.5 w-3.5" />
                        </button>
                        <div x-show="historyOpen" x-transition.origin.top.right style="display: none"
                             class="absolute right-0 z-40 mt-2 w-80 rounded-xl border border-slate-100 bg-white p-2 shadow-lift">
                            <p class="px-3 pb-2 pt-1 text-xs font-semibold uppercase tracking-wide text-slate-400">Versions</p>
                            <ul class="max-h-80 space-y-0.5 overflow-y-auto">
                                <template x-for="v in versions" :key="v.version">
                                    <li class="flex items-center justify-between gap-3 rounded-lg px-3 py-2 hover:bg-slate-50">
                                        <div class="min-w-0">
                                            <p class="flex items-center gap-2 text-sm font-semibold text-ink">
                                                <span>Version <span x-text="v.version"></span></span>
                                                <span x-show="v.version === version" class="badge-success py-0.5"><x-icon name="check" class="h-3.5 w-3.5" /> Current</span>
                                            </p>
                                            <p class="truncate text-xs text-slate-500" x-text="v.date + ' · ' + v.author"></p>
                                        </div>
                                        <form method="POST" action="{{ route('admin.templates.restore', $template) }}" x-show="v.version !== version" @submit="confirmRestore($event, v.version)" class="shrink-0">
                                            @csrf
                                            <input type="hidden" name="version" :value="v.version">
                                            <button class="link-action rounded text-xs {{ $focus }}">Restore as new version</button>
                                        </form>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </div>

                    <button type="button" class="btn-secondary" @click="preview()" :disabled="previewing">
                        <span x-show="previewing" style="display: none">{!! $spinner !!}</span>
                        <x-icon name="eye" class="h-4 w-4" x-show="!previewing" />
                        <span x-text="previewing ? 'Rendering…' : 'Preview PDF'">Preview PDF</span>
                    </button>
                    <button type="button" class="btn-primary" @click="save()" :disabled="saving" title="Save (Ctrl+S)">
                        <span x-show="saving" style="display: none">{!! $spinner !!}</span>
                        <x-icon name="check" class="h-4 w-4" x-show="!saving" />
                        <span x-text="saving ? 'Saving…' : 'Save'">Save</span>
                    </button>
                </div>
            </div>

            {{-- Server validation and request errors, above the canvas --}}
            <div x-show="errors.length" style="display: none" class="alert-danger" role="alert">
                <x-icon name="x" class="h-5 w-5" />
                <ul class="flex-1 space-y-0.5">
                    <template x-for="(message, i) in errors" :key="i">
                        <li x-text="message"></li>
                    </template>
                </ul>
                <button type="button" class="rounded p-0.5 hover:bg-danger/10 {{ $focus }}" @click="errors = []; errorIds = []" title="Dismiss">
                    <x-icon name="x" class="h-4 w-4" /><span class="sr-only">Dismiss</span>
                </button>
            </div>

            <div class="grid items-start gap-4 lg:grid-cols-[15rem_minmax(0,1fr)_19rem]">
                {{-- Left: add elements and layers --}}
                <div class="card space-y-4 p-3">
                    <div>
                        <h2 class="px-1 pb-2 font-display text-sm font-semibold text-ink">Add elements</h2>
                        <div class="space-y-0.5">
                            @foreach (['text', 'field', 'sentence', 'image'] as $type)
                                <button type="button" class="{{ $addBtn }}" @click="add('{{ $type }}')" :disabled="atLimit">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-primary/10 text-primary"><x-icon :name="$types[$type][0]" class="h-4 w-4" /></span>
                                    {{ $types[$type][1] }}
                                </button>
                            @endforeach
                            <button type="button" class="{{ $addBtn }}" @click="addLogo()" :disabled="atLimit || uploading === 'logo'">
                                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                    <span x-show="uploading === 'logo'" style="display: none">{!! $spinner !!}</span>
                                    <x-icon name="building" class="h-4 w-4" x-show="uploading !== 'logo'" />
                                </span>
                                Department logo
                            </button>
                            @foreach (['signature', 'qr'] as $type)
                                <button type="button" class="{{ $addBtn }}" @click="add('{{ $type }}')" :disabled="atLimit">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-primary/10 text-primary"><x-icon :name="$types[$type][0]" class="h-4 w-4" /></span>
                                    {{ $types[$type][1] }}
                                </button>
                            @endforeach
                        </div>
                        <p x-show="atLimit" style="display: none" class="form-hint px-1">The template has the maximum of {{ $state['limits']['elements'] }} elements.</p>
                    </div>

                    <div class="border-t border-slate-100 pt-4">
                        <div class="flex items-baseline justify-between px-1">
                            <h2 class="font-display text-sm font-semibold text-ink">Layers</h2>
                            <span class="text-xs text-slate-400" x-text="elements.length + ' / ' + limits.elements"></span>
                        </div>
                        <p class="form-hint px-1 pb-2">Later layers are drawn on top.</p>
                        <p x-show="!elements.length" style="display: none" class="px-1 py-2 text-sm text-slate-500">No elements yet. Add one above.</p>
                        <ul class="max-h-[22rem] space-y-0.5 overflow-y-auto">
                            <template x-for="(el, i) in elements" :key="el.id">
                                <li class="flex items-center gap-0.5 rounded-lg"
                                    :class="selectedId === el.id ? 'bg-primary/10 text-primary' : (errorIds.includes(el.id) ? 'bg-danger/10 text-danger' : 'text-slate-600 hover:bg-slate-50')">
                                    <button type="button" class="flex min-w-0 flex-1 items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm {{ $focus }}" @click="select(el.id)" :aria-current="selectedId === el.id">
                                        @foreach ($types as $type => [$icon, $label])
                                            <template x-if="el.type === '{{ $type }}'"><x-icon :name="$icon" class="h-4 w-4 opacity-70" /></template>
                                        @endforeach
                                        <span class="truncate" x-text="layerLabel(el)"></span>
                                    </button>
                                    <button type="button" class="rounded p-1 text-slate-400 hover:text-primary disabled:invisible {{ $focus }}" @click="moveLayer(i, -1)" :disabled="i === 0" title="Move back (drawn earlier)">
                                        <x-icon name="chevron-up" class="h-3.5 w-3.5" /><span class="sr-only">Move back</span>
                                    </button>
                                    <button type="button" class="rounded p-1 text-slate-400 hover:text-primary disabled:invisible {{ $focus }}" @click="moveLayer(i, 1)" :disabled="i === elements.length - 1" title="Move forward (drawn later)">
                                        <x-icon name="chevron-down" class="h-3.5 w-3.5" /><span class="sr-only">Move forward</span>
                                    </button>
                                </li>
                            </template>
                        </ul>
                    </div>
                </div>

                {{-- Centre: the page --}}
                <div class="space-y-2">
                    <div class="relative rounded-2xl bg-slate-100 p-6" @pointerdown.self="selectedId = null">
                        <div x-ref="page" data-certificate-canvas class="relative w-full select-none bg-white shadow-lift"
                             :style="`aspect-ratio: ${pageW} / ${pageH}; container-type: inline-size;`"
                             @pointerdown.self="selectedId = null">
                            <template x-if="backgroundUrl">
                                <img :src="backgroundUrl" alt="" draggable="false" class="pointer-events-none absolute inset-0 h-full w-full" style="object-fit: fill;">
                            </template>

                            <template x-for="el in elements" :key="el.id">
                                <div class="absolute cursor-move touch-none" :style="boxStyle(el)"
                                     :class="selectedId === el.id ? 'ring-2 ring-primary' : (errorIds.includes(el.id) ? 'ring-2 ring-danger' : 'hover:outline hover:outline-1 hover:outline-dashed hover:outline-primary/60')"
                                     @pointerdown.stop="startDrag($event, el, 'move')">
                                    <div class="pointer-events-none absolute overflow-hidden" :style="innerStyle(el)">
                                        <template x-if="el.type === 'text' || el.type === 'field' || el.type === 'sentence'">
                                            <div data-fit x-effect="refit(el, $el)" :style="textStyle(el.style) + ' white-space: pre-line; overflow-wrap: anywhere;'" x-text="displayText(el)"></div>
                                        </template>

                                        <template x-if="el.type === 'image'">
                                            <div class="absolute inset-0">
                                                <template x-if="assetUrl(el.asset_id)">
                                                    <img :src="assetUrl(el.asset_id)" alt="" draggable="false" class="absolute inset-0 h-full w-full object-contain">
                                                </template>
                                                <template x-if="!assetUrl(el.asset_id)">
                                                    <div class="absolute inset-0 flex flex-col items-center justify-center gap-1 border border-dashed border-slate-300 bg-slate-50/80 text-[11px] font-medium text-slate-400">
                                                        <x-icon name="photo" class="h-5 w-5" /> Choose an image
                                                    </div>
                                                </template>
                                            </div>
                                        </template>

                                        <template x-if="el.type === 'signature'">
                                            <div class="absolute inset-0">
                                                <template x-if="sigUrl(el)">
                                                    <img :src="sigUrl(el)" alt="" draggable="false" class="absolute inset-x-0 top-0 h-[60%] w-full object-contain">
                                                </template>
                                                <template x-if="!sigUrl(el)">
                                                    <div class="absolute inset-x-[15%] top-0 h-[60%] border-b border-dashed border-slate-300"></div>
                                                </template>
                                                <div class="absolute inset-x-0 bottom-0 h-[40%] overflow-hidden">
                                                    <div data-fit x-effect="refit(el, $el)" style="overflow-wrap: anywhere;">
                                                        <div x-show="sigName(el)" :style="textStyle(el.style, 1, 'center')" x-text="sigName(el)"></div>
                                                        <div x-show="sigTitle(el)" :style="textStyle(el.style, 0.85, 'center', false)" x-text="sigTitle(el)"></div>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>

                                        <template x-if="el.type === 'qr'">
                                            <x-certificate-qr class="absolute inset-0" />
                                        </template>
                                    </div>

                                    {{-- Selection: resize handle and mini bar --}}
                                    <template x-if="selectedId === el.id">
                                        <div>
                                            <span class="absolute -bottom-1.5 -right-1.5 z-20 h-3 w-3 cursor-se-resize rounded-sm bg-primary ring-2 ring-white"
                                                  @pointerdown.stop="startDrag($event, el, 'resize')" title="Drag to resize"></span>
                                            <div class="absolute right-0 z-20 flex gap-0.5 rounded-lg bg-white p-1 shadow-lift ring-1 ring-slate-200"
                                                 :class="el.y < 12 ? 'top-full mt-2' : 'bottom-full mb-2'" @pointerdown.stop>
                                                <button type="button" class="rounded-md p-1.5 text-slate-500 hover:bg-primary/10 hover:text-primary {{ $focus }}" @click="duplicate()" title="Duplicate (Ctrl+D)">
                                                    <x-icon name="duplicate" class="h-4 w-4" /><span class="sr-only">Duplicate</span>
                                                </button>
                                                <button type="button" class="rounded-md p-1.5 text-slate-500 hover:bg-danger/10 hover:text-danger {{ $focus }}" @click="remove()" title="Delete (Delete key)">
                                                    <x-icon name="trash" class="h-4 w-4" /><span class="sr-only">Delete</span>
                                                </button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>

                            {{-- Snap guides at the page's centre lines --}}
                            <div x-show="guides.v" style="display: none" class="pointer-events-none absolute inset-y-0 left-1/2 z-20 w-px -translate-x-1/2 bg-secondary"></div>
                            <div x-show="guides.h" style="display: none" class="pointer-events-none absolute inset-x-0 top-1/2 z-20 h-px -translate-y-1/2 bg-secondary"></div>
                        </div>

                        {{-- Readout for the selected element --}}
                        <div x-show="selected" style="display: none" class="pointer-events-none absolute bottom-1 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-md bg-white/90 px-2.5 py-0.5 text-[11px] font-medium tabular-nums text-slate-600 ring-1 ring-slate-200" x-text="readout"></div>
                    </div>
                    <p class="px-1 text-xs text-slate-500">
                        Drag to move and drag the corner to resize. Arrow keys nudge 1 mm (Shift: 5 mm); Delete removes. The canvas shows a sample student; Preview PDF shows the exact print.
                    </p>
                </div>

                {{-- Right: properties --}}
                <div>
                    <div x-show="!selected" class="card flex flex-col items-center gap-3 p-6 text-center">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-slate-100 text-slate-400"><x-icon name="sliders" class="h-5 w-5" /></span>
                        <p class="text-sm text-slate-500">Select an element to edit it.</p>
                    </div>

                    <template x-if="selected">
                        <div class="card space-y-5 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <h2 class="font-display text-sm font-semibold text-ink" x-text="@js($typeLabels)[selected.type]"></h2>
                                <div class="flex gap-1">
                                    <button type="button" class="btn-soft btn-sm px-2" @click="duplicate()" title="Duplicate"><x-icon name="duplicate" class="h-4 w-4" /><span class="sr-only">Duplicate</span></button>
                                    <button type="button" class="btn-soft-danger btn-sm px-2" @click="remove()" title="Delete"><x-icon name="trash" class="h-4 w-4" /><span class="sr-only">Delete</span></button>
                                </div>
                            </div>

                            {{-- Content --}}
                            <section class="space-y-3">
                                <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-400">Content</h3>

                                <template x-if="selected.type === 'text'">
                                    <div>
                                        <label for="p-text" class="form-label">Text</label>
                                        <textarea id="p-text" rows="3" class="form-input" x-model="selected.text" :maxlength="limits.text"></textarea>
                                    </div>
                                </template>

                                <template x-if="selected.type === 'field'">
                                    <div>
                                        <label for="p-field" class="form-label">Field</label>
                                        <select id="p-field" class="form-input" x-model="selected.field">
                                            <template x-for="f in fields" :key="f.key">
                                                <option :value="f.key" x-text="f.label" :selected="f.key === selected.field"></option>
                                            </template>
                                        </select>
                                        <p class="form-hint">Sample: <span class="font-medium text-slate-700" x-text="values[selected.field]"></span></p>
                                    </div>
                                </template>

                                <template x-if="selected.type === 'sentence'">
                                    <div>
                                        <label for="p-sentence" class="form-label">Sentence</label>
                                        <textarea id="p-sentence" rows="4" class="form-input" x-ref="sentence" x-model="selected.text" :maxlength="limits.text"></textarea>
                                        <p class="form-hint">Insert a field at the cursor:</p>
                                        <div class="mt-2 flex flex-wrap gap-1.5">
                                            <template x-for="f in fields" :key="f.key">
                                                <button type="button" class="badge-primary transition hover:bg-primary hover:text-white {{ $focus }}" @click="insertPlaceholder(f.key)" :title="'{' + f.key + '}'">
                                                    <x-icon name="plus" class="h-3 w-3" /><span x-text="f.label"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </div>
                                </template>

                                <template x-if="selected.type === 'signature'">
                                    <div>
                                        <span class="form-label">Signature of</span>
                                        <div class="mt-1.5 grid gap-1 rounded-lg bg-slate-100 p-1" role="group" aria-label="Signature of">
                                            <button type="button" class="{{ $segment }} justify-start" :class="!isPrincipal(selected) ? '{{ $segOn }}' : '{{ $segOff }}'"
                                                    :aria-pressed="!isPrincipal(selected)" @click="setSource(selected, 'department')">This department (HoD)</button>
                                            <button type="button" class="{{ $segment }} justify-start" :class="isPrincipal(selected) ? '{{ $segOn }}' : '{{ $segOff }}'"
                                                    :aria-pressed="isPrincipal(selected)" @click="setSource(selected, 'principal')">College Principal (set in Settings)</button>
                                        </div>
                                    </div>
                                </template>

                                <template x-if="selected.type === 'signature' && isPrincipal(selected)">
                                    <div class="space-y-2 rounded-lg bg-slate-50 p-3 text-sm ring-1 ring-slate-200">
                                        <template x-if="principal.url">
                                            <img :src="principal.url" alt="The Principal's signature" class="h-12 w-full object-contain">
                                        </template>
                                        <p><span class="font-medium text-slate-900" x-text="principal.name || 'Name not set'"></span><br><span class="text-slate-500" x-text="principal.title"></span></p>
                                        <p x-show="!principal.url" class="form-hint">Upload the Principal's signature in Settings (super admin). Until then certificates print the name and title only.</p>
                                        <p x-show="principal.url" class="form-hint">The same for every department. Changed only in Settings by the super admin.</p>
                                    </div>
                                </template>

                                <template x-if="selected.type === 'image' || (selected.type === 'signature' && !isPrincipal(selected))">
                                    <div class="space-y-3">
                                        <div>
                                            <div class="flex items-center justify-between">
                                                <span class="form-label" x-text="selected.type === 'signature' ? 'Signature image' : 'Image'"></span>
                                                <label class="btn-soft btn-sm cursor-pointer focus-within:ring-4 focus-within:ring-primary/20">
                                                    <span x-show="uploading === 'image' || uploading === 'signature'">{!! $spinner !!}</span>
                                                    <x-icon name="upload" class="h-4 w-4" x-show="uploading !== 'image' && uploading !== 'signature'" />
                                                    Upload
                                                    <input type="file" accept="image/png,image/jpeg" class="sr-only" @change="uploadFor($event.target)" :disabled="uploading">
                                                </label>
                                            </div>
                                            <div class="mt-2 grid grid-cols-3 gap-2">
                                                <template x-if="selected.type === 'signature'">
                                                    <button type="button" class="flex aspect-square items-center justify-center rounded-lg bg-slate-50 text-xs font-medium text-slate-500 ring-1 transition {{ $focus }}"
                                                            :class="!selected.asset_id ? 'ring-2 ring-primary' : 'ring-slate-200 hover:ring-primary/50'"
                                                            :aria-pressed="!selected.asset_id" @click="selected.asset_id = null">No image</button>
                                                </template>
                                                <template x-for="a in assetsFor(selected.type)" :key="a.id">
                                                    <button type="button" class="relative aspect-square overflow-hidden rounded-lg bg-slate-50 ring-1 transition {{ $focus }}"
                                                            :class="Number(selected.asset_id) === a.id ? 'ring-2 ring-primary' : 'ring-slate-200 hover:ring-primary/50'"
                                                            :aria-pressed="Number(selected.asset_id) === a.id" :title="a.original_name" @click="selected.asset_id = a.id">
                                                        <img :src="a.url" alt="" class="h-full w-full object-contain p-1" loading="lazy">
                                                        <span class="sr-only" x-text="a.original_name"></span>
                                                        <span x-show="Number(selected.asset_id) === a.id" class="absolute right-1 top-1 rounded-full bg-primary p-0.5 text-white"><x-icon name="check" class="h-3 w-3" /></span>
                                                    </button>
                                                </template>
                                            </div>
                                            <p x-show="!assetsFor(selected.type).length" class="form-hint">No images yet. Upload a PNG or JPG (up to 5 MB).</p>
                                        </div>
                                        <template x-if="selected.type === 'signature'">
                                            <div class="space-y-3">
                                                <div>
                                                    <label for="p-sig-name" class="form-label">Name</label>
                                                    <input id="p-sig-name" type="text" class="form-input" x-model="selected.name" :maxlength="limits.label" placeholder="e.g. Dr. R. Sharma">
                                                </div>
                                                <div>
                                                    <label for="p-sig-title" class="form-label">Title</label>
                                                    <input id="p-sig-title" type="text" class="form-input" x-model="selected.title" :maxlength="limits.label" placeholder="e.g. Principal">
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                <template x-if="selected.type === 'qr'">
                                    <p class="flex items-start gap-2 text-sm text-slate-600"><x-icon name="qr" class="h-5 w-5 text-primary" /> Links to the public verification page.</p>
                                </template>
                            </section>

                            {{-- Style --}}
                            <template x-if="isText(selected)">
                                <section class="space-y-3 border-t border-slate-100 pt-4">
                                    <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-400">Style</h3>
                                    <div>
                                        <label for="p-font" class="form-label">Font</label>
                                        <select id="p-font" class="form-input" @change="setFont($event.target.value)">
                                            @foreach ($fonts as $value => $label)
                                                <option value="{{ $value }}" :selected="selected.style.font === '{{ $value }}'">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label for="p-size" class="form-label">Size (pt)</label>
                                        <div class="mt-1.5 flex items-center gap-1.5">
                                            <button type="button" class="btn-secondary btn-sm px-2" @click="stepSize(-1)" :disabled="selected.style.size <= limits.minSize" title="Smaller"><x-icon name="minus" class="h-4 w-4" /><span class="sr-only">Smaller</span></button>
                                            <input id="p-size" type="number" class="form-input !mt-0 text-center" :min="limits.minSize" :max="limits.maxSize" step="1"
                                                   x-model.number="selected.style.size" @change="clampEl(selected)">
                                            <button type="button" class="btn-secondary btn-sm px-2" @click="stepSize(1)" :disabled="selected.style.size >= limits.maxSize" title="Larger"><x-icon name="plus" class="h-4 w-4" /><span class="sr-only">Larger</span></button>
                                        </div>
                                    </div>
                                    <div>
                                        <label for="p-color" class="form-label">Colour</label>
                                        <div class="mt-1.5 flex items-center gap-2">
                                            <input id="p-color" type="color" class="h-9 w-11 shrink-0 cursor-pointer rounded-lg border border-slate-200 bg-white p-1 {{ $focus }}"
                                                   :value="selected.style.color.toLowerCase()" @input="setColor($event.target.value)">
                                            <label for="p-color-hex" class="sr-only">Colour hex value</label>
                                            <input id="p-color-hex" type="text" class="form-input !mt-0 font-mono uppercase" maxlength="7" :value="selected.style.color"
                                                   @change="setColor($event.target.value); $event.target.value = selected.style.color">
                                        </div>
                                        <div class="mt-2 flex flex-wrap gap-2" role="group" aria-label="Brand colours">
                                            <template x-for="s in swatches" :key="s.label">
                                                <button type="button" class="h-6 w-6 rounded-full ring-offset-2 transition {{ $focus }}"
                                                        :class="selected.style.color === s.value ? 'ring-2 ring-primary' : 'ring-1 ring-slate-200'"
                                                        :style="`background-color: ${s.value}`" :title="s.label + ' ' + s.value" :aria-pressed="selected.style.color === s.value"
                                                        @click="setColor(s.value)"><span class="sr-only" x-text="s.label"></span></button>
                                            </template>
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-start gap-4">
                                        <div>
                                            <span class="form-label">Emphasis</span>
                                            <div class="mt-1.5 flex gap-1.5">
                                                <button type="button" class="h-9 w-9 rounded-lg border border-slate-200 text-sm font-bold transition disabled:cursor-not-allowed disabled:opacity-40 {{ $focus }}"
                                                        :class="selected.style.bold && hasFaces(selected) ? 'border-primary/30 bg-primary/10 text-primary' : 'text-slate-600 hover:border-primary'"
                                                        :aria-pressed="selected.style.bold && hasFaces(selected)" :disabled="!hasFaces(selected)" @click="selected.style.bold = !selected.style.bold" title="Bold">B<span class="sr-only">old</span></button>
                                                <button type="button" class="h-9 w-9 rounded-lg border border-slate-200 font-serif text-sm italic transition disabled:cursor-not-allowed disabled:opacity-40 {{ $focus }}"
                                                        :class="selected.style.italic && hasFaces(selected) ? 'border-primary/30 bg-primary/10 text-primary' : 'text-slate-600 hover:border-primary'"
                                                        :aria-pressed="selected.style.italic && hasFaces(selected)" :disabled="!hasFaces(selected)" @click="selected.style.italic = !selected.style.italic" title="Italic">I<span class="sr-only">talic</span></button>
                                            </div>
                                        </div>
                                        <div x-show="selected.type !== 'signature'">
                                            <span class="form-label">Alignment</span>
                                            <div class="mt-1.5 inline-flex rounded-lg bg-slate-100 p-1" role="group" aria-label="Alignment">
                                                @foreach (['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'] as $align => $label)
                                                    <button type="button" class="{{ $segment }}" :class="selected.style.align === '{{ $align }}' ? '{{ $segOn }}' : '{{ $segOff }}'"
                                                            :aria-pressed="selected.style.align === '{{ $align }}'" @click="selected.style.align = '{{ $align }}'" title="{{ $label }}">
                                                        <x-icon :name="'align-'.$align" class="h-4 w-4" /><span class="sr-only">{{ $label }}</span>
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                    <p x-show="!hasFaces(selected)" class="form-hint">Bold and italic: Not available for this font.</p>
                                </section>
                            </template>

                            {{-- Position --}}
                            <section class="space-y-3 border-t border-slate-100 pt-4">
                                <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-400">Position (mm)</h3>
                                <div class="grid grid-cols-2 gap-3">
                                    @foreach (['x' => 'X', 'y' => 'Y', 'w' => 'Width', 'h' => 'Height'] as $key => $label)
                                        <div>
                                            <label for="p-{{ $key }}" class="form-label text-xs">{{ $label }}</label>
                                            <input id="p-{{ $key }}" type="number" step="0.1" min="0" class="form-input !mt-1"
                                                   x-model.number="selected.{{ $key }}" @change="clampEl(selected)">
                                        </div>
                                    @endforeach
                                </div>
                                <div>
                                    <span class="form-label text-xs">Rotation</span>
                                    <div class="mt-1 inline-flex rounded-lg bg-slate-100 p-1" role="group" aria-label="Rotation">
                                        @foreach ([0, 90] as $r)
                                            <button type="button" class="{{ $segment }}" :class="Number(selected.rotation) === {{ $r }} ? '{{ $segOn }}' : '{{ $segOff }}'"
                                                    :aria-pressed="Number(selected.rotation) === {{ $r }}" @click="setRotation(selected, {{ $r }})">
                                                @if ($r === 90)<x-icon name="rotate" class="h-3.5 w-3.5" />@endif
                                                {{ $r }}°
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </section>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        {{-- Save toast --}}
        <div x-show="toast" x-transition role="status" style="display: none"
             class="fixed bottom-6 right-6 z-50 flex items-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-semibold text-success shadow-lg ring-1 ring-slate-200">
            <x-icon name="check-circle" class="h-5 w-5" /> <span x-text="toast"></span>
        </div>
    </div>
</x-app-layout>
