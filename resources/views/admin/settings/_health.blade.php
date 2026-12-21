{{-- System health (super admin, Settings): the lms:doctor checks run by the web server's PHP. Details never hold secrets. --}}
@php
    $pill = ['ok' => 'badge-success', 'warn' => 'badge-warning', 'fail' => 'badge-danger', 'info' => 'badge-neutral'];
    $word = ['ok' => 'OK', 'warn' => 'Warning', 'fail' => 'Problem', 'info' => 'Info'];
    $problems = collect($health)->where('status', 'fail')->count();
    $warnings = collect($health)->where('status', 'warn')->count();
@endphp
<section class="mt-6" aria-labelledby="system-health-heading">
    <div class="card card-body">
        <h2 id="system-health-heading" class="text-base font-semibold text-slate-900">System health</h2>
        <p class="mt-1 text-sm text-slate-500">
            @if ($problems === 0 && $warnings === 0)
                All checks passed.
            @else
                {{ $problems }} {{ Str::plural('problem', $problems) }}, {{ $warnings }} {{ Str::plural('warning', $warnings) }}.
            @endif
        </p>
        <p class="form-hint mt-2">Checked by the web server's PHP; <code>php artisan lms:doctor</code> checks the command-line PHP, which can have different limits.</p>
    </div>
    <div class="table-wrap mt-3">
        <table class="data-table">
            <thead><tr><th>Status</th><th>Check</th><th>Detail</th></tr></thead>
            <tbody>
            @foreach ($health as $result)
                <tr class="align-top" data-check="{{ $result->key }}">
                    <td><span class="{{ $pill[$result->status] ?? 'badge-neutral' }}">{{ $word[$result->status] ?? $result->status }}</span></td>
                    <td class="font-medium text-slate-900 whitespace-nowrap">{{ $result->label }}</td>
                    <td>
                        <span class="break-words">{{ $result->detail }}</span>
                        @if ($result->fix !== null && in_array($result->status, ['fail', 'warn'], true))
                            <span class="mt-1 block text-xs text-slate-500">Fix: <span class="break-words">{{ $result->fix }}</span></span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
