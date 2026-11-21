@php
    $rows = collect(old('bands', $bands->map(fn ($b) => ['min_percent' => $b->min_percent, 'label' => $b->label])->all()))
        ->map(fn ($r) => ['min_percent' => $r['min_percent'] ?? '', 'label' => $r['label'] ?? ''])->values();
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Certificates', 'Grade bands']" /></x-slot>
    <div class="space-y-6">
        <x-page-header title="Certificates" :subtitle="$department->name">
            @if ($departments->isNotEmpty())
                <x-slot name="actions">
                    <label for="dept-switch" class="sr-only">Department</label>
                    <select id="dept-switch" class="form-input max-w-xs" onchange="window.location = this.value">
                        @foreach ($departments as $d)
                            <option value="{{ route('admin.grade-bands.edit', $d) }}" @selected($d->id === $department->id)>{{ $d->name }}</option>
                        @endforeach
                    </select>
                </x-slot>
            @endif
        </x-page-header>

        <x-flash />

        @include('admin.certificates._tabs', ['active' => 'grades'])

        <form method="POST" action="{{ route('admin.grade-bands.update', $department) }}" class="card max-w-2xl"
              x-data="{
                  rows: @js($rows).map((r, n) => ({ ...r, uid: n })),
                  next: {{ $rows->count() }},
                  score: 82,
                  add() { this.rows.push({ min_percent: '', label: '', uid: this.next++ }); this.$nextTick(() => this.$refs.rows.querySelector('li:last-child input')?.focus()); },
                  remove(i) { this.rows.splice(i, 1); },
                  get grade() {
                      const s = Number(this.score);
                      const match = this.rows
                          .filter(r => r.min_percent !== '' && String(r.label).trim() !== '' && Number(r.min_percent) <= s)
                          .sort((a, b) => Number(b.min_percent) - Number(a.min_percent))[0];
                      return match ? String(match.label).trim() : null;
                  },
              }">
            @csrf
            @method('PUT')
            <div class="card-head">
                <h2 class="font-display text-base font-semibold text-ink">Grade bands</h2>
            </div>
            <div class="space-y-5 p-6">
                <p class="text-sm text-slate-600">Optional. If set, certificates can print a grade. The highest band at or below the student's score is used.</p>

                <p x-show="rows.length === 0" class="rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-500" @if ($rows->isNotEmpty()) style="display: none" @endif>
                    No grade bands. Certificates will leave the grade blank.
                </p>

                <ul class="space-y-3" x-ref="rows">
                    <template x-for="(row, i) in rows" :key="row.uid">
                        <li class="flex flex-wrap items-center gap-3">
                            <label class="flex items-center gap-2 text-sm text-slate-600">
                                <span>From</span>
                                <input type="number" min="0" max="100" required class="form-input w-20" :name="`bands[${i}][min_percent]`" x-model="row.min_percent" :aria-label="`Band ${i + 1} starting percentage`">
                                <span>%</span>
                            </label>
                            <span class="text-slate-300" aria-hidden="true">→</span>
                            <label class="flex items-center gap-2 text-sm text-slate-600">
                                <span>Grade</span>
                                <input type="text" maxlength="20" required class="form-input w-28" :name="`bands[${i}][label]`" x-model="row.label" :aria-label="`Band ${i + 1} grade`">
                            </label>
                            <button type="button" class="ms-auto rounded-lg p-2 text-slate-400 transition hover:bg-danger/10 hover:text-danger focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-primary/20"
                                    @click="remove(i)" :aria-label="`Remove band ${i + 1}`">
                                <x-icon name="x" class="h-4 w-4" />
                            </button>
                        </li>
                    </template>
                </ul>

                <button type="button" class="btn-soft btn-sm" @click="add()"><x-icon name="plus" class="h-4 w-4" /> Add band</button>

                <p x-show="rows.length > 0" class="flex flex-wrap items-center gap-1.5 text-sm text-slate-600" @if ($rows->isEmpty()) style="display: none" @endif>
                    <span>A student scoring</span>
                    <input type="number" min="0" max="100" class="form-input w-20 py-1" x-model="score" aria-label="Example score">
                    <span>%</span>
                    <span x-show="grade">gets grade <strong class="text-ink" x-text="grade"></strong></span>
                    <span x-show="! grade">gets no grade</span>
                </p>
            </div>
            <div class="flex justify-end rounded-b-2xl border-t border-slate-100 bg-slate-50 px-6 py-4">
                <button class="btn-primary">Save grade bands</button>
            </div>
        </form>
    </div>
</x-app-layout>
