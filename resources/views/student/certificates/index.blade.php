@php
    $tz = config('certificates.timezone');
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Certificates']" /></x-slot>
    <div class="space-y-6">
        <x-page-header title="My certificates" subtitle="Download your certificates or share the verification link." />

        @if ($certificates->isEmpty() && $pending->isEmpty())
            <div class="card">
                <x-empty-state icon="award" title="No certificates yet" text="Finish a course and pass its quiz to earn your first certificate.">
                    <a href="{{ route('student.catalogue') }}" class="btn-primary btn-sm mt-4"><x-icon name="book" class="h-4 w-4" /> Browse courses</a>
                </x-empty-state>
            </div>
        @else
            <div class="grid gap-6 sm:grid-cols-2">
                @foreach ($certificates as $certificate)
                    @php
                        $values = $thumbnail->values($certificate);
                        $revoked = $certificate->isRevoked();
                        $score = collect([$values['score_marks'] ?? '', $values['score_percent'] ?? ''])->filter()->implode(' · ');
                    @endphp
                    <article class="card overflow-hidden {{ $revoked ? 'opacity-60' : '' }}">
                        @if ($certificate->templateVersion)
                            <div class="border-b border-slate-100 bg-slate-100 p-4">
                                <div class="overflow-hidden rounded-xl shadow-card ring-1 ring-slate-200">
                                    <x-certificate-canvas :version="$certificate->templateVersion" :values="$values"
                                        :asset-urls="$thumbnail->certificateAssetUrls($certificate)" :principal="$thumbnail->principal($certificate)" :qr-url="$thumbnail->qrUrl($certificate)" />
                                </div>
                            </div>
                        @endif

                        <div class="card-body space-y-4">
                            <div class="space-y-2">
                                <h2 class="font-display text-lg font-semibold text-ink">{{ $values['course_title'] ?? '' }}</h2>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="badge-primary"><x-icon name="building" class="h-3.5 w-3.5" />{{ $values['course_department'] ?? $certificate->department?->name }}</span>
                                    @if ($score !== '')
                                        <span class="badge-success"><x-icon name="check-circle" class="h-3.5 w-3.5" />{{ $score }}</span>
                                    @endif
                                    @if ($revoked)
                                        <span class="badge-danger"><x-icon name="x" class="h-3.5 w-3.5" />Revoked on {{ $certificate->revoked_at->copy()->setTimezone($tz)->format('j F Y') }}</span>
                                    @endif
                                </div>
                            </div>

                            <dl class="space-y-1 text-sm text-slate-500">
                                <div><dt class="sr-only">Issue date</dt><dd>Issued {{ $values['issue_date'] ?? $certificate->issued_at->copy()->setTimezone($tz)->format('j F Y') }}</dd></div>
                                <div><dt class="sr-only">Certificate number</dt><dd class="font-mono text-sm text-ink">{{ $certificate->number }}</dd></div>
                            </dl>

                            @unless ($revoked)
                                <div class="flex flex-wrap items-center gap-2"
                                     x-data="{
                                        copied: false,
                                        manual: false,
                                        done() { this.copied = true; setTimeout(() => this.copied = false, 2000); },
                                        fallback() {
                                            this.manual = true;
                                            this.$nextTick(() => {
                                                this.$refs.link.focus();
                                                this.$refs.link.select();
                                                try { if (document.execCommand('copy')) this.done(); } catch (e) {}
                                            });
                                        },
                                        copy() {
                                            const url = this.$refs.link.value;
                                            if (navigator.clipboard && window.isSecureContext) {
                                                navigator.clipboard.writeText(url).then(() => this.done(), () => this.fallback());
                                            } else {
                                                this.fallback();
                                            }
                                        },
                                     }">
                                    <a href="{{ route('student.certificates.download', $certificate) }}" class="btn-primary btn-sm"><x-icon name="download" class="h-4 w-4" /> Download PDF</a>
                                    <button type="button" class="btn-soft btn-sm" x-on:click="copy()">
                                        <x-icon name="duplicate" class="h-4 w-4" />
                                        <span x-text="copied ? 'Copied ✓' : 'Copy verification link'">Copy verification link</span>
                                    </button>
                                    <span class="sr-only" role="status" x-text="copied ? 'Verification link copied' : ''"></span>
                                    <label class="w-full" x-show="manual" style="display: none;">
                                        <span class="form-hint">Copy this link:</span>
                                        <input type="text" readonly value="{{ $thumbnail->verifyUrl($certificate) }}" x-ref="link" class="form-input font-mono text-xs" x-on:focus="$event.target.select()">
                                    </label>
                                </div>
                            @endunless
                        </div>
                    </article>
                @endforeach

                @foreach ($pending as $enrollment)
                    <article class="card">
                        <div class="card-body flex items-start gap-4">
                            <span class="tile-amber h-12 w-12 rounded-xl"><x-icon name="clock" class="h-6 w-6" /></span>
                            <div class="min-w-0 space-y-2">
                                <h2 class="font-display text-lg font-semibold text-ink">{{ $enrollment->course->title }}</h2>
                                <span class="badge-primary"><x-icon name="building" class="h-3.5 w-3.5" />{{ $enrollment->course->department->name }}</span>
                                <p class="font-semibold text-ink">Certificate pending</p>
                                <p class="text-sm text-slate-500">Your department is finishing the certificate design. It will appear here automatically.</p>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
