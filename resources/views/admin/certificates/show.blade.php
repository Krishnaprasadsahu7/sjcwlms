@php
    $tz = config('certificates.timezone');
    $values = $thumbnail->values($certificate);
    $revoked = $certificate->isRevoked();
    $user = auth()->user();
    $canRevoke = ! $revoked && $user->can('revoke', $certificate);
    $canReissue = ! $revoked && $user->can('reissue', $certificate);
    $date = fn ($d) => $d->copy()->setTimezone($tz)->format('j F Y');
    $fields = [
        'student_name' => 'Student',
        'student_email' => 'Email',
        'roll_number' => 'Roll number',
        'student_department' => 'Home department',
        'course_title' => 'Course',
        'course_department' => 'Course department',
        'score_marks' => 'Marks',
        'score_percent' => 'Score',
        'grade' => 'Grade',
        'completion_date' => 'Completed',
        'issue_date' => 'Issued',
        'course_duration' => 'Duration',
    ];
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Certificates', 'Issued certificates', $certificate->number]" /></x-slot>
    <div class="space-y-6">
        <x-page-header :title="$certificate->number" :subtitle="($values['student_name'] ?? '').' · '.($values['course_title'] ?? '')">
            <x-slot name="actions">
                <a href="{{ route('admin.certificates.index') }}" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Issued certificates</a>
            </x-slot>
        </x-page-header>

        <x-flash />

        @if ($revoked)
            <div class="alert-danger" role="status">
                <x-icon name="x" />
                <span>Revoked on {{ $date($certificate->revoked_at) }}. The verification page shows this certificate as revoked.</span>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <div class="card overflow-hidden">
                    <div class="bg-slate-100 p-4 sm:p-6">
                        @if ($certificate->templateVersion)
                            <div class="overflow-hidden rounded-xl shadow-card ring-1 ring-slate-200 {{ $revoked ? 'opacity-60' : '' }}">
                                <x-certificate-canvas :version="$certificate->templateVersion" :values="$values"
                                    :asset-urls="$thumbnail->certificateAssetUrls($certificate)" :principal="$thumbnail->principal($certificate)" :qr-url="$thumbnail->qrUrl($certificate)" />
                            </div>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 px-5 py-4">
                        <a href="{{ route('certificates.download', $certificate) }}" class="btn-primary"><x-icon name="download" class="h-4 w-4" /> Download PDF</a>
                        @if ($revoked)
                            <span class="badge-danger"><x-icon name="x" class="h-3.5 w-3.5" />Revoked</span>
                        @else
                            <span class="badge-success"><x-icon name="check" class="h-3.5 w-3.5" />Valid</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="space-y-6">
                <section class="card">
                    <div class="card-head"><h2 class="section-title">Details</h2></div>
                    <dl class="card-body divide-y divide-slate-100 text-sm">
                        <div class="flex justify-between gap-4 py-2 first:pt-0">
                            <dt class="text-slate-500">Certificate number</dt>
                            <dd class="font-mono text-ink">{{ $certificate->number }}</dd>
                        </div>
                        @foreach ($fields as $key => $label)
                            @continue(($values[$key] ?? '') === '')
                            <div class="flex justify-between gap-4 py-2">
                                <dt class="text-slate-500">{{ $label }}</dt>
                                <dd class="text-right font-medium text-ink">{{ $values[$key] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                <section class="card">
                    <div class="card-head"><h2 class="section-title">Verification link</h2></div>
                    <div class="card-body space-y-3"
                         x-data="{
                            copied: false,
                            done() { this.copied = true; setTimeout(() => this.copied = false, 2000); },
                            copy() {
                                const field = this.$refs.link;
                                if (navigator.clipboard && window.isSecureContext) {
                                    navigator.clipboard.writeText(field.value).then(() => this.done(), () => { field.select(); });
                                } else {
                                    field.focus();
                                    field.select();
                                    try { if (document.execCommand('copy')) this.done(); } catch (e) {}
                                }
                            },
                         }">
                        <label for="verify-link" class="sr-only">Verification link</label>
                        <input id="verify-link" type="text" readonly value="{{ $thumbnail->verifyUrl($certificate) }}" x-ref="link" class="form-input font-mono text-xs" x-on:focus="$event.target.select()">
                        <button type="button" class="btn-soft btn-sm" x-on:click="copy()">
                            <x-icon name="duplicate" class="h-4 w-4" />
                            <span x-text="copied ? 'Copied ✓' : 'Copy link'">Copy link</span>
                        </button>
                        <span class="sr-only" role="status" x-text="copied ? 'Verification link copied' : ''"></span>
                    </div>
                </section>

                <section class="card">
                    <div class="card-head"><h2 class="section-title">History</h2></div>
                    <ol class="card-body space-y-3 text-sm">
                        @if ($replaces)
                            <li class="flex gap-3">
                                <span class="tile-violet h-8 w-8 rounded-lg"><x-icon name="rotate" class="h-4 w-4" /></span>
                                <span>Reissued from <a href="{{ route('admin.certificates.show', $replaces) }}" class="link-action font-mono">{{ $replaces->number }}</a></span>
                            </li>
                        @endif
                        <li class="flex gap-3">
                            <span class="tile-teal h-8 w-8 rounded-lg"><x-icon name="award" class="h-4 w-4" /></span>
                            <span>Issued {{ $date($certificate->issued_at) }}</span>
                        </li>
                        @if ($revoked)
                            <li class="flex gap-3">
                                <span class="tile-rose h-8 w-8 rounded-lg"><x-icon name="x" class="h-4 w-4" /></span>
                                <span>
                                    Revoked {{ $date($certificate->revoked_at) }}
                                    @if ($certificate->revoke_reason && ! $certificate->replacedBy)<span class="block text-slate-500">Reason: {{ $certificate->revoke_reason }}</span>@endif
                                </span>
                            </li>
                        @endif
                        @if ($certificate->replacedBy)
                            <li class="flex gap-3">
                                <span class="tile-violet h-8 w-8 rounded-lg"><x-icon name="rotate" class="h-4 w-4" /></span>
                                <span>Reissued as <a href="{{ route('admin.certificates.show', $certificate->replacedBy) }}" class="link-action font-mono">{{ $certificate->replacedBy->number }}</a></span>
                            </li>
                        @endif
                    </ol>
                </section>

                @if ($canRevoke || $canReissue || $canReset)
                    <section class="card">
                        <div class="card-head"><h2 class="section-title">Actions</h2></div>
                        <div class="card-body flex flex-wrap gap-3">
                            @if ($canReissue)
                                <button type="button" class="btn-soft" x-data @click="$dispatch('open-modal', 'reissue-certificate')"><x-icon name="rotate" class="h-4 w-4" /> Reissue</button>
                            @endif
                            @if ($canRevoke)
                                <button type="button" class="btn-soft-danger" x-data @click="$dispatch('open-modal', 'revoke-certificate')"><x-icon name="x" class="h-4 w-4" /> Revoke</button>
                            @endif
                            @if ($canReset)
                                <button type="button" class="btn-soft-danger" x-data @click="$dispatch('open-modal', 'reset-enrolment')">Reset enrolment</button>
                            @endif
                        </div>
                    </section>
                @endif
            </div>
        </div>
    </div>

    @if ($canReissue)
        <x-modal name="reissue-certificate" maxWidth="md" focusable>
            <form method="POST" action="{{ route('admin.certificates.reissue', $certificate) }}" class="space-y-5 p-6">
                @csrf
                <div>
                    <h2 class="font-display text-lg font-semibold text-ink">Reissue certificate</h2>
                    <p class="mt-1 text-sm text-slate-500">Reissue creates a new certificate number with the student's current name and the latest template. The score and completion date stay the same. The current certificate will show as revoked.</p>
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" x-on:click="$dispatch('close')">Cancel</button>
                    <button class="btn-primary">Reissue</button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($canRevoke)
        <x-modal name="revoke-certificate" :show="$errors->has('reason')" maxWidth="md" focusable>
            <form method="POST" action="{{ route('admin.certificates.revoke', $certificate) }}" class="space-y-5 p-6">
                @csrf
                <div>
                    <h2 class="font-display text-lg font-semibold text-ink">Revoke certificate</h2>
                    <p class="mt-1 text-sm text-slate-500">Revoking is final. The verification page will show this certificate as revoked.</p>
                </div>
                <div>
                    <label class="form-label" for="revoke-reason">Reason</label>
                    <textarea id="revoke-reason" name="reason" required minlength="5" maxlength="500" rows="3" class="form-input">{{ old('reason') }}</textarea>
                    <p class="form-hint">5 to 500 characters. Kept for staff; never shown on the verification page.</p>
                    @error('reason')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" x-on:click="$dispatch('close')">Cancel</button>
                    <button class="btn-danger">Revoke</button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($canReset)
        <x-modal name="reset-enrolment" maxWidth="md" focusable>
            <form method="POST" action="{{ route('admin.enrollments.reset', $enrollment) }}" class="space-y-5 p-6">
                @csrf
                <div>
                    <h2 class="font-display text-lg font-semibold text-ink">Reset enrolment</h2>
                    <p class="mt-1 text-sm text-slate-500">Reset clears lesson progress and gives the student a fresh set of quiz attempts. Past attempts are kept for the record.</p>
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" x-on:click="$dispatch('close')">Cancel</button>
                    <button class="btn-danger">Reset enrolment</button>
                </div>
            </form>
        </x-modal>
    @endif
</x-app-layout>
