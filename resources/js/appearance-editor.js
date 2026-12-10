// Alpine state for the super admin Appearance screen (resources/views/admin/appearance/edit.blade.php).
// The contrast maths is a copy of App\Support\Appearance\Contrast (keep them alike).
const HEX = /^#[0-9A-Fa-f]{6}$/;
const MINIMUM = 4.5;
const MAX_LINKS = 8;

function luminance(hex) {
    const value = HEX.test(hex) ? hex : '#000000';
    const channel = (i) => {
        const c = parseInt(value.slice(i, i + 2), 16) / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * channel(1) + 0.7152 * channel(3) + 0.0722 * channel(5);
}

function ratio(a, b) {
    const la = luminance(a);
    const lb = luminance(b);
    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

export default function appearanceEditor(initial) {
    return {
        colours: { ...initial.colours },
        defaults: initial.defaults,
        pairs: initial.pairs,
        images: { ...initial.images, banners: [...(initial.images.banners || [])] },
        links: (initial.links || []).map((l) => ({ label: l.label || '', url: l.url || '' })),
        maxLinks: MAX_LINKS,
        maxBanners: initial.maxBanners,
        uploadUrl: initial.uploadUrl,
        brandingUrl: initial.brandingUrl,
        brandingPlaceholder: initial.brandingPlaceholder,
        uploading: null,
        uploadError: '',
        dirty: false,
        // 'edit' or 'preview' (the Preview tab: admin/appearance/preview.blade.php).
        tab: 'edit',

        init() {
            if (this.links.length === 0) this.links.push({ label: '', url: '' });
            // Any edit in the main form makes the page "unsaved" until Save draft.
            this.$refs.form?.addEventListener('input', () => { this.dirty = true; });
            this.$refs.form?.addEventListener('submit', () => { this.dirty = false; });
            window.addEventListener('beforeunload', (e) => {
                if (this.dirty) e.preventDefault();
            });
        },

        validHex(v) {
            return HEX.test(v || '');
        },

        // Value for <input type="color">, which only takes lower-case #rrggbb.
        swatch(key) {
            const v = this.colours[key];
            return this.validHex(v) ? v.toLowerCase() : '#000000';
        },

        pick(key, value) {
            this.colours[key] = value.toUpperCase();
            this.dirty = true;
        },

        colour(key) {
            if (key.startsWith('#')) return key;
            return this.validHex(this.colours[key]) ? this.colours[key] : this.defaults[key];
        },

        get warnings() {
            return this.pairs
                .map((p) => ({ label: p.label, ratio: ratio(this.colour(p.fg), this.colour(p.bg)) }))
                .filter((w) => w.ratio < MINIMUM)
                .map((w) => ({ label: w.label, ratio: w.ratio.toFixed(2) }));
        },

        url(file) {
            return file ? this.brandingUrl.replace(this.brandingPlaceholder, file) : '';
        },

        async upload(kind, event) {
            const input = event.target;
            const file = input.files && input.files[0];
            if (!file) return;
            this.uploading = kind;
            this.uploadError = '';
            const body = new FormData();
            body.append('kind', kind);
            body.append('file', file);
            try {
                const res = await fetch(this.uploadUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body,
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const errors = data.errors ? Object.values(data.errors).flat() : [];
                    this.uploadError = errors[0] || data.message || 'The image could not be uploaded.';
                    return;
                }
                if (kind === 'banner') this.images.banners.push(data.file);
                else if (kind === 'login_background') this.images.background_image = data.file;
                else this.images[kind] = data.file;
            } catch {
                this.uploadError = 'The image could not be uploaded. Check your connection and try again.';
            } finally {
                this.uploading = null;
                input.value = '';
            }
        },

        removeImage(kind) {
            if (kind === 'login_background') this.images.background_image = null;
            else this.images[kind] = null;
            this.dirty = true;
        },

        removeBanner(i) {
            this.images.banners.splice(i, 1);
            this.dirty = true;
        },

        addLink() {
            if (this.links.length < MAX_LINKS) this.links.push({ label: '', url: '' });
        },

        removeLink(i) {
            this.links.splice(i, 1);
            if (this.links.length === 0) this.links.push({ label: '', url: '' });
            this.dirty = true;
        },
    };
}
