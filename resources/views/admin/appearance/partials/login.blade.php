<section class="card">
    <div class="card-head"><h2 class="section-title">Login and landing page</h2></div>
    <div class="space-y-5 p-6" x-data="{ bgType: @js($f['login']['background_type']) }">
        <fieldset>
            <legend class="form-label">Login page background</legend>
            <div class="flex flex-wrap gap-4">
                @foreach (['colour' => 'A colour', 'image' => 'A picture'] as $value => $label)
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="radio" name="login[background_type]" value="{{ $value }}" x-model="bgType" class="form-check" @checked($f['login']['background_type'] === $value)> {{ $label }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <div x-show="bgType === 'colour'" @if ($f['login']['background_type'] !== 'colour') style="display: none" @endif>
            <label class="form-label" for="login-bg-colour">Background colour <span class="font-normal text-slate-400">(optional)</span></label>
            <input id="login-bg-colour" name="login[background_colour]" value="{{ $f['login']['background_colour'] }}" maxlength="7" pattern="#[0-9A-Fa-f]{6}" placeholder="#F5F7FB" class="form-input max-w-[10rem] font-mono uppercase">
            <p class="form-hint">Leave blank for the built-in look.</p>
        </div>
        <div x-show="bgType === 'image'" class="max-w-md" @if ($f['login']['background_type'] !== 'image') style="display: none" @endif>
            @include('admin.appearance.partials.image-field', ['kind' => 'login_background', 'key' => 'background_image', 'name' => 'login[background_image]', 'value' => $f['login']['background_image'], 'label' => 'Background picture', 'hint' => 'PNG or JPG, up to 5 MB; resized to 1920 px.'])
        </div>
        <div>
            <label class="form-label" for="welcome-heading">Welcome heading</label>
            <input id="welcome-heading" name="login[welcome_heading]" value="{{ $f['login']['welcome_heading'] }}" maxlength="120" class="form-input">
        </div>
        <div>
            <label class="form-label" for="welcome-text">Welcome text</label>
            <textarea id="welcome-text" name="login[welcome_text]" rows="3" maxlength="600" class="form-input">{{ $f['login']['welcome_text'] }}</textarea>
            <p class="form-hint">Plain text, up to 600 characters. Line breaks are kept.</p>
        </div>
        <div>
            <p class="form-label">Landing page banners</p>
            <p x-show="uploadError" x-text="uploadError" class="mb-2 text-sm text-danger" role="alert" style="display: none"></p>
            {{-- Without JavaScript these keep the saved banners; with it the list below replaces them. --}}
            @foreach ((array) $f['login']['banners'] as $banner)
                <input type="hidden" name="login[banners][]" value="{{ $banner }}" x-bind:disabled="true">
            @endforeach
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <template x-for="(banner, i) in images.banners" :key="banner">
                    <li class="relative overflow-hidden rounded-xl ring-1 ring-slate-200">
                        <img :src="url(banner)" alt="" class="aspect-[16/6] w-full object-cover">
                        <input type="hidden" name="login[banners][]" :value="banner">
                        <button type="button" @click="removeBanner(i)" class="btn-secondary btn-sm absolute right-2 top-2" :aria-label="`Remove banner ${i + 1}`"><x-icon name="trash" class="h-4 w-4" /></button>
                    </li>
                </template>
            </ul>
            <label x-show="images.banners.length < maxBanners" class="btn-secondary btn-sm mt-3 cursor-pointer">
                <x-icon name="upload" class="h-4 w-4" />
                <span x-text="uploading === 'banner' ? 'Uploading…' : 'Add banner'">Add banner</span>
                <input type="file" accept="image/png,image/jpeg" class="sr-only" @change="upload('banner', $event)" :disabled="uploading !== null">
            </label>
            <p class="form-hint">Up to {{ \App\Support\Appearance\AppearanceDefaults::MAX_BANNERS }} pictures, shown as a slider on the landing page. Resized to 1920 px.</p>
        </div>
    </div>
</section>
