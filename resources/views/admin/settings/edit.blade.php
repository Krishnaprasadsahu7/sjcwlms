<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Settings']" /></x-slot>
    <div class="max-w-3xl">
        <x-page-header title="Settings" subtitle="Portal-wide options that apply to every department." />
        <div class="mt-6">
            <x-form-card :action="route('admin.settings.update')" method="PUT" submit="Save settings">
                <p class="form-hint">The college name, logo and colours are on the <a href="{{ route('admin.appearance.edit') }}" class="link-action">Appearance</a> page.</p>

                <div class="divide-y divide-slate-100 rounded-xl ring-1 ring-slate-200">
                    @foreach ([['signup_enabled', 'Allow student self sign-up', 'Students can register with an allowed college email.', $signup_enabled], ['signup_requires_approval', 'New sign-ups need approval', 'When off, students can log in as soon as they sign up.', $signup_requires_approval], ['bulk_upload_enabled', 'Allow bulk student upload', 'Super admins can import students from Excel or CSV.', $bulk_upload_enabled], ['weekly_summary_enabled', 'Email department admins a weekly summary', 'Every Monday morning: new enrolments, completions, quiz pass rate and flagged videos for their department. Off by default.', $weekly_summary_enabled]] as [$key, $label, $hint, $value])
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
        <div class="card card-body mt-6" id="principal-signature">
            <h2 class="text-base font-semibold text-slate-900">Principal's signature</h2>
            <p class="form-hint">Set once for the whole college. It prints wherever a certificate template has a "College Principal" signature, as the standard layout does at the bottom right. Each department adds its own Head of Department signature on its certificate templates page. Certificates already issued never change.</p>
            @if ($principal_missing->isNotEmpty())
                <div class="mt-3 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900" data-principal-missing>
                    <p><strong>{{ $principal_missing->count() }} {{ Str::plural('department', $principal_missing->count()) }}</strong> {{ $principal_missing->count() === 1 ? 'has a default template' : 'have default templates' }} that {{ $principal_missing->count() === 1 ? 'does' : 'do' }} not print this signature: {{ $principal_missing->pluck('name')->implode(', ') }}.</p>
                    <p class="mt-1">Open each template in the designer and set a signature to "College Principal (set in Settings)".</p>
                </div>
            @endif
            <div class="mt-4 grid gap-6 sm:grid-cols-[12rem_1fr]">
                <div>
                    <div class="flex aspect-[3/1] items-center justify-center overflow-hidden rounded-lg bg-slate-50 ring-1 ring-slate-200">
                        @if ($principal['url'])
                            <img src="{{ $principal['url'] }}" alt="Current Principal's signature" class="h-full w-full object-contain p-2">
                        @else
                            <span class="text-xs text-slate-400">No signature yet</span>
                        @endif
                    </div>
                    @if ($principal['url'])
                        <form method="POST" action="{{ route('admin.settings.principal-signature.destroy') }}" class="mt-2" data-confirm="Remove the Principal's signature image? New certificates then print only the name and title.">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="link-action text-sm">Remove image</button>
                        </form>
                    @endif
                </div>
                <form method="POST" action="{{ route('admin.settings.principal-signature.update') }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div>
                        <label class="form-label" for="principal-signature-file">{{ $principal['url'] ? 'Replace the image' : 'Signature image' }}</label>
                        <input id="principal-signature-file" type="file" name="signature" accept="image/png,image/jpeg,image/webp">
                        <p class="form-hint">PNG, JPG or WebP, up to 2 MB. A PNG with a transparent background looks best.</p>
                        @error('signature')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="form-label" for="principal-name">Principal's name</label>
                            <input id="principal-name" name="name" value="{{ old('name', $principal['name']) }}" maxlength="100" class="form-input" placeholder="e.g. Dr. A. Kumar">
                            @error('name')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="form-label" for="principal-title">Title</label>
                            <input id="principal-title" name="title" value="{{ old('title', $principal['title']) }}" maxlength="100" class="form-input" placeholder="Principal">
                            @error('title')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary">Save signature</button>
                    </div>
                </form>
            </div>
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
        @if (isset($health) && auth()->user()?->isSuperAdmin())
            @include('admin.settings._health')
        @endif
    </div>
</x-app-layout>
