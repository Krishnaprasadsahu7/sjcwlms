<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Settings']" /></x-slot>
    <div class="max-w-3xl">
        <x-page-header title="Settings" subtitle="Portal-wide options that apply to every department." />
        <div class="mt-6">
            <x-form-card :action="route('admin.settings.update')" method="PUT" submit="Save settings">
                <div>
                    <label class="form-label" for="college_name">College name</label>
                    <input id="college_name" name="college_name" value="{{ old('college_name', $college_name) }}" required maxlength="150" class="form-input">
                    <p class="form-hint">Shown in the sidebar, login page and emails.</p>
                </div>

                <div class="divide-y divide-slate-100 rounded-xl ring-1 ring-slate-200">
                    @foreach ([['signup_enabled', 'Allow student self sign-up', 'Students can register with an allowed college email and wait for approval.', $signup_enabled], ['bulk_upload_enabled', 'Allow bulk student upload', 'Super admins can import students from Excel or CSV.', $bulk_upload_enabled], ['weekly_summary_enabled', 'Email department admins a weekly summary', 'Every Monday morning: new enrolments, completions, quiz pass rate and flagged videos for their department. Off by default.', $weekly_summary_enabled]] as [$key, $label, $hint, $value])
                        <label class="flex cursor-pointer items-start justify-between gap-4 p-4">
                            <span>
                                <span class="block text-sm font-medium text-slate-900">{{ $label }}</span>
                                <span class="block text-sm text-slate-500">{{ $hint }}</span>
                            </span>
                            <input type="hidden" name="{{ $key }}" value="0">
                            <input type="checkbox" name="{{ $key }}" value="1" class="form-check mt-1 h-5 w-5" @checked(old($key, $value))>
                        </label>
                    @endforeach
                </div>

                <div>
                    <label class="form-label" for="allowed_email_domains">Allowed email domains</label>
                    <textarea id="allowed_email_domains" name="allowed_email_domains" rows="4" class="form-input font-mono" placeholder="college.edu">{{ old('allowed_email_domains', $domains) }}</textarea>
                    <p class="form-hint">One per line. Self sign-up only accepts these domains.</p>
                </div>
            </x-form-card>
        </div>
        <div class="card card-body mt-6">
            <h2 class="text-base font-semibold text-slate-900">Email</h2>
            <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Mailer</dt><dd class="font-medium text-slate-900">{{ $mailer }}</dd></div>
                <div><dt class="text-slate-500">From address</dt><dd class="font-medium text-slate-900">{{ $mail_from }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-slate-500">Links in emails use</dt><dd class="font-medium text-slate-900">{{ $app_url }}</dd></div>
            </dl>
            @if ($app_url_warning)
                <p class="mt-3 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">Email links will point to this address, which is not a public https address. Set APP_URL in <code>.env</code> to the real site address (including any subfolder), then check APP_URL again here.</p>
            @endif
            <p class="form-hint mt-3">Email is configured in the server <code>.env</code> file (MAIL_*), never here.</p>
            <form method="POST" action="{{ route('admin.settings.test-email') }}" class="mt-4">
                @csrf
                <button type="submit" class="btn-secondary">Send test email</button>
            </form>
            @if ($failed_emails > 0)
                <div class="mt-4 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    <p><strong>{{ $failed_emails }} {{ Str::plural('email', $failed_emails) }} failed</strong> after all their tries. Retry them once the mail settings are fixed.</p>
                    <form method="POST" action="{{ route('admin.settings.retry-failed-emails') }}" class="mt-2">
                        @csrf
                        <button type="submit" class="btn-secondary">Retry failed emails</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
