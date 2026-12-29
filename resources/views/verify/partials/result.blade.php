{{--
    One verification result. $result comes from VerifyController::result() and holds only
    the details printed on the certificate (never the email, roll number or revoke reason).
--}}
@php($college = \App\Support\Settings::get('college_name'))
<section class="card overflow-hidden" aria-live="polite" aria-labelledby="verify-status">
    @if ($result['status'] === 'valid')
        <div class="flex items-center gap-3 bg-success/10 px-6 py-4 text-success">
            <x-icon name="check-circle" class="h-6 w-6 shrink-0" />
            <p id="verify-status" class="font-display text-lg font-semibold">Valid certificate</p>
        </div>
    @elseif ($result['status'] === 'revoked')
        <div class="flex items-center gap-3 bg-danger/10 px-6 py-4 text-danger">
            <x-icon name="x" class="h-6 w-6 shrink-0" />
            <p id="verify-status" class="font-display text-lg font-semibold">Revoked on {{ $result['revoked_on'] }}</p>
        </div>
    @else
        <div class="flex items-center gap-3 bg-slate-100 px-6 py-4 text-slate-600">
            <x-icon name="x" class="h-6 w-6 shrink-0" />
            <p id="verify-status" class="font-display text-lg font-semibold">Certificate not found. Check the number and try again.</p>
        </div>
    @endif

    @if ($result['status'] !== 'missing')
        <div class="card-body space-y-6">
            <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                @foreach ([
                    ['Student', $result['student'], ''],
                    ['Course', $result['course'], ''],
                    ['Department', $result['department'], ''],
                    ['Score', $result['score'], ''],
                    ['Issued on', $result['issued_on'], ''],
                    ['Certificate number', $result['number'], 'font-mono'],
                ] as [$label, $value, $class])
                    <div class="min-w-0">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ $label }}</dt>
                        <dd class="mt-1 break-words text-sm font-semibold text-ink {{ $class }}">{{ $value !== '' ? $value : '—' }}</dd>
                    </div>
                @endforeach
            </dl>

            @if ($result['version'])
                <figure class="rounded-2xl bg-slate-100 p-3 sm:p-5">
                    <div class="overflow-hidden rounded-xl shadow-card ring-1 ring-slate-200 {{ $result['status'] === 'revoked' ? 'opacity-60' : '' }}">
                        <x-certificate-canvas :version="$result['version']" :values="$result['values']" :asset-urls="$result['asset_urls']" :principal="$result['principal']" :qr-url="$result['qr_url']" />
                    </div>
                    <figcaption class="sr-only">Certificate {{ $result['number'] }}</figcaption>
                </figure>
            @endif
        </div>
    @endif

    <div class="flex flex-col gap-3 border-t border-slate-100 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
        <span class="flex items-center gap-2 text-sm font-semibold text-ink"><x-brand-logo surface="#FFFFFF" height="h-7" square="w-7" /> {{ $college }}</span>
        <p class="text-xs text-slate-500">This page shows only the details printed on the certificate.</p>
    </div>
</section>
