<section class="card">
    <div class="card-head"><h2 class="section-title">Announcement bar</h2></div>
    <div class="space-y-5 p-6">
        <label class="flex items-center gap-3 text-sm font-medium text-slate-900">
            <input type="hidden" name="announcement[enabled]" value="0">
            <input type="checkbox" name="announcement[enabled]" value="1" class="form-check h-5 w-5" @checked($f['announcement']['enabled'])>
            Show the announcement bar
        </label>
        <div>
            <label class="form-label" for="announcement-text">Message</label>
            <input id="announcement-text" name="announcement[text]" value="{{ $f['announcement']['text'] }}" maxlength="200" class="form-input">
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label class="form-label" for="announcement-colour">Colour</label>
                <input id="announcement-colour" name="announcement[colour]" value="{{ $f['announcement']['colour'] }}" maxlength="7" pattern="#[0-9A-Fa-f]{6}" class="form-input font-mono uppercase">
            </div>
            <div>
                <label class="form-label" for="announcement-ends">Hide after <span class="font-normal text-slate-400">(optional)</span></label>
                <input id="announcement-ends" type="date" name="announcement[ends_at]" value="{{ $f['announcement']['ends_at'] }}" class="form-input">
            </div>
        </div>
    </div>
</section>
