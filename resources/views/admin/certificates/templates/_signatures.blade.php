{{--
    "Signatures on certificates": the department's HoD signature (image + name), saved as a new
    version of the default template, and the college-wide Principal's, read only (Settings).
--}}
@php
    $principal = $signatures['principal'];
    $template = $signatures['template'];
    $elementErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'elements.'))->flatten();
@endphp
<section class="card card-body" aria-labelledby="signatures-heading">
    <h2 id="signatures-heading" class="font-display text-base font-semibold text-ink">Signatures on certificates</h2>
    <p class="form-hint">The Head of Department signs at the bottom left and the Principal at the bottom right. Saving here makes a new version of the default template; certificates already issued never change. Courses that use their own template are not affected: change those in the designer.</p>

    <div class="mt-4 grid gap-6 lg:grid-cols-2">
        <div>
            <h3 class="text-sm font-semibold text-slate-900">Head of Department</h3>
            @if ($template && $signatures['archived'])
                <p class="mt-2 text-sm text-slate-600">{{ \App\Http\Controllers\Admin\CertificateSignatureController::archivedMessage($template) }}</p>
            @elseif (! $template)
                <p class="mt-2 text-sm text-slate-600">{{ $department->name }} has no default template yet. Set one below with "Set as default".</p>
            @elseif (! $signatures['has_hod'])
                <p class="mt-2 text-sm text-slate-600">The default template "{{ $template->name }}" has no Head of Department signature. Add a signature titled "Head of Department" in the <a href="{{ route('admin.templates.edit', $template) }}" class="link-action">designer</a>.</p>
            @else
                <form method="POST" action="{{ route('admin.templates.hod-signature', $department) }}" enctype="multipart/form-data" class="mt-2 space-y-3">
                    @csrf
                    <div class="flex items-center gap-4">
                        <div class="flex h-16 w-44 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-50 ring-1 ring-slate-200">
                            @if ($signatures['hod_url'])
                                <img src="{{ $signatures['hod_url'] }}" alt="Current Head of Department signature" class="h-full w-full object-contain p-1.5">
                            @else
                                <span class="text-xs text-slate-400">No signature image</span>
                            @endif
                        </div>
                        <div class="min-w-0">
                            <label class="form-label" for="hod-signature">{{ $signatures['hod_url'] ? 'Replace the image' : 'Signature image' }}</label>
                            <input id="hod-signature" type="file" name="hod_signature" accept="image/png,image/jpeg,image/webp" class="max-w-full text-sm">
                            <p class="form-hint">PNG, JPG or WebP, up to 2 MB. A transparent PNG looks best.</p>
                        </div>
                    </div>
                    @error('hod_signature')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                    <div>
                        <label class="form-label" for="hod-name">HoD's name</label>
                        <input id="hod-name" name="hod_name" value="{{ old('hod_name', $signatures['hod_name']) }}" maxlength="100" class="form-input" placeholder="e.g. Dr. R. Sharma">
                        @error('hod_name')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                    <p class="text-xs text-slate-500">Saves into "{{ $template->name }}" (the default template).</p>
                    <button type="submit" class="btn-primary btn-sm">Save HoD signature</button>
                </form>
            @endif
            @error('hod')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
            @foreach ($elementErrors as $message)
                <p class="mt-2 text-sm text-danger">{{ $message }}</p>
            @endforeach
        </div>

        <div>
            <h3 class="text-sm font-semibold text-slate-900">Principal <span class="font-normal text-slate-500">(same for every department)</span></h3>
            @if ($template && ! $signatures['uses_principal'])
                <p class="mt-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900" data-principal-missing>This template does not use the college Principal. Set a signature to "College Principal (set in Settings)" in the <a href="{{ route('admin.templates.edit', $template) }}" class="link-action">designer</a>.</p>
            @endif
            <div class="mt-2 flex items-center gap-4">
                <div class="flex h-16 w-44 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-50 ring-1 ring-slate-200">
                    @if ($principal['url'])
                        <img src="{{ $principal['url'] }}" alt="The Principal's signature" class="h-full w-full object-contain p-1.5">
                    @else
                        <span class="text-xs text-slate-400">Not uploaded yet</span>
                    @endif
                </div>
                <div class="min-w-0 text-sm">
                    <p class="font-medium text-slate-900">{{ $principal['name'] !== '' ? $principal['name'] : 'Name not set' }}</p>
                    <p class="text-slate-500">{{ $principal['title'] }}</p>
                    @if ($isSuper)
                        <a href="{{ route('admin.settings.edit') }}#principal-signature" class="link-action mt-1 inline-block">Change in Settings</a>
                    @else
                        <p class="form-hint">Set by the super admin in Settings.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
