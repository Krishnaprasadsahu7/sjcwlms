<section class="card">
    <div class="card-head"><h2 class="section-title">Identity</h2></div>
    <div class="space-y-5 p-6">
        <div>
            <label class="form-label" for="college_name">College name</label>
            <input id="college_name" name="college_name" value="{{ $f['college_name'] }}" required maxlength="150" class="form-input">
            <p class="form-hint">Shown in the header, page titles, login page and emails.</p>
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label class="form-label" for="short_name">Short name <span class="font-normal text-slate-400">(optional)</span></label>
                <input id="short_name" name="identity[short_name]" value="{{ $f['identity']['short_name'] }}" maxlength="30" class="form-input">
                <p class="form-hint">Up to 30 characters, for small screens.</p>
            </div>
            <div>
                <label class="form-label" for="tagline">Tagline <span class="font-normal text-slate-400">(optional)</span></label>
                <input id="tagline" name="identity[tagline]" value="{{ $f['identity']['tagline'] }}" maxlength="150" class="form-input">
            </div>
        </div>
        <p x-show="uploadError" x-text="uploadError" class="text-sm text-danger" role="alert" style="display: none"></p>
        <div class="grid gap-4 md:grid-cols-3">
            @include('admin.appearance.partials.image-field', ['kind' => 'logo_light', 'key' => 'logo_light', 'name' => 'identity[logo_light]', 'value' => $f['identity']['logo_light'], 'label' => 'Logo', 'hint' => 'For light headers. PNG or JPG, up to 5 MB; resized to 600 px.'])
            @include('admin.appearance.partials.image-field', ['kind' => 'logo_dark', 'key' => 'logo_dark', 'name' => 'identity[logo_dark]', 'value' => $f['identity']['logo_dark'], 'label' => 'Logo for dark headers', 'hint' => 'Optional. Used when the header background is dark.'])
            @include('admin.appearance.partials.image-field', ['kind' => 'favicon', 'key' => 'favicon', 'name' => 'identity[favicon]', 'value' => $f['identity']['favicon'], 'label' => 'Browser tab icon', 'hint' => 'Cropped to a 64 × 64 square from the centre.'])
        </div>
        <p class="form-hint">Uploaded images go into the draft straight away. Removing one takes effect when you save the draft.</p>
    </div>
</section>
