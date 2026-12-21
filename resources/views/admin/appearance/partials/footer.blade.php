<section class="card">
    <div class="card-head"><h2 class="section-title">Footer</h2></div>
    <div class="space-y-5 p-6">
        <div>
            <label class="form-label" for="footer-text">Footer text</label>
            <textarea id="footer-text" name="footer[text]" rows="2" maxlength="300" class="form-input">{{ $f['footer']['text'] }}</textarea>
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label class="form-label" for="footer-email">Contact email</label>
                <input id="footer-email" type="email" name="footer[contact_email]" value="{{ $f['footer']['contact_email'] }}" maxlength="255" class="form-input">
            </div>
            <div>
                <label class="form-label" for="footer-phone">Contact phone</label>
                <input id="footer-phone" name="footer[contact_phone]" value="{{ $f['footer']['contact_phone'] }}" maxlength="30" class="form-input">
            </div>
        </div>
        <div>
            <label class="form-label" for="footer-address">Address</label>
            <textarea id="footer-address" name="footer[address]" rows="2" maxlength="300" class="form-input">{{ $f['footer']['address'] }}</textarea>
        </div>
        <div>
            <p class="form-label">Links</p>
            {{-- Without JavaScript these keep the saved links; with it the rows below replace them. --}}
            @foreach ((array) $f['footer']['links'] as $i => $link)
                <input type="hidden" name="footer[links][{{ $i }}][label]" value="{{ $link['label'] ?? '' }}" x-bind:disabled="true">
                <input type="hidden" name="footer[links][{{ $i }}][url]" value="{{ $link['url'] ?? '' }}" x-bind:disabled="true">
            @endforeach
            <ul class="space-y-2">
                <template x-for="(link, i) in links" :key="i">
                    <li class="flex flex-wrap items-center gap-2">
                        <input :name="`footer[links][${i}][label]`" x-model="link.label" maxlength="40" placeholder="Label" class="form-input w-40" :aria-label="`Link ${i + 1} label`">
                        <input :name="`footer[links][${i}][url]`" x-model="link.url" type="url" placeholder="https://" class="form-input min-w-0 flex-1" :aria-label="`Link ${i + 1} web address`">
                        <button type="button" @click="removeLink(i)" class="link-danger text-sm" :aria-label="`Remove link ${i + 1}`"><x-icon name="trash" class="h-4 w-4" /></button>
                    </li>
                </template>
            </ul>
            <button type="button" x-show="links.length < maxLinks" @click="addLink()" class="btn-soft btn-sm mt-2"><x-icon name="plus" class="h-4 w-4" /> Add link</button>
            <p class="form-hint">Up to {{ \App\Support\Appearance\AppearanceDefaults::MAX_FOOTER_LINKS }} links, each starting with http:// or https://.</p>
        </div>
        <div>
            <p class="form-label">Social links <span class="font-normal text-slate-400">(optional, https:// only)</span></p>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'x' => 'X'] as $key => $label)
                    <div>
                        <label class="sr-only" for="social-{{ $key }}">{{ $label }}</label>
                        <div class="flex items-center gap-2">
                            <span class="w-20 shrink-0 text-sm text-slate-600">{{ $label }}</span>
                            <input id="social-{{ $key }}" type="url" name="footer[social][{{ $key }}]" value="{{ $f['footer']['social'][$key] ?? '' }}" placeholder="https://" class="form-input">
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>
