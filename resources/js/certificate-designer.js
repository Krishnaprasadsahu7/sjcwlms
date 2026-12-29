// Alpine state for the certificate designer (resources/views/admin/certificates/templates/designer.blade.php).
// Lengths are millimetres from the page's top-left corner, like the PDF renderer and the
// server's element schema (App\Support\Certificates\TemplateElements).
import { fitText } from './certificate-fit';

const SNAP_MM = 1; // positions snap to whole millimetres
const GUIDE_MM = 1; // centre lines catch an element whose centre is this close
const MIN_BOX_MM = 3;
const PT_TO_MM = 0.3528;
const NO_FACES = ['script', 'devanagari']; // no bold or italic faces in the PDF
const TEXT_TYPES = ['text', 'field', 'sentence', 'signature'];
const STYLE_DEFAULTS = { font: 'sans', size: 16, color: '#000000', bold: false, italic: false, align: 'center' };
const FAMILIES = {
    sans: "ui-sans-serif, system-ui, 'DejaVu Sans', Arial, sans-serif",
    serif: "Georgia, 'DejaVu Serif', 'Times New Roman', serif",
    script: "'Great Vibes', cursive",
    devanagari: "'Noto Sans Devanagari', sans-serif",
};
const ASSET_TYPES = { image: ['image', 'logo'], signature: ['signature'] };
const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;
const HOD_TITLE = 'Head of Department';

const round1 = (n) => Math.round(n * 10) / 10;
const clamp = (n, lo, hi) => Math.min(Math.max(n, lo), Math.max(lo, hi));
const num = (n) => String(Math.round(n * 10000) / 10000);
const finite = (n, fallback = 0) => (Number.isFinite(Number(n)) && n !== '' && n !== null ? Number(n) : fallback);

function cssHex(name) {
    const parts = getComputedStyle(document.documentElement).getPropertyValue(`--c-${name}`).trim().split(/\s+/).map(Number);
    if (parts.length !== 3 || parts.some((p) => !Number.isFinite(p))) return null;
    return '#' + parts.map((p) => p.toString(16).padStart(2, '0')).join('').toUpperCase();
}

export default function certificateDesigner(initial) {
    return {
        name: initial.name,
        version: initial.version,
        pageSize: initial.pageSize,
        orientation: initial.orientation,
        backgroundAssetId: initial.backgroundAssetId ?? null,
        elements: (initial.elements || []).map((el) => ({ ...el, style: { ...STYLE_DEFAULTS, ...(el.style || {}) } })),
        pageSizes: initial.pageSizes,
        fields: initial.fields,
        values: initial.values,
        assets: initial.assets || [],
        versions: initial.versions || [],
        departmentId: initial.departmentId,
        // The college-wide Principal's signature (Admin → Settings): { name, title, url|null }.
        principal: initial.principal || { name: '', title: 'Principal', url: null },
        me: initial.me,
        limits: initial.limits,
        urls: initial.urls,

        selectedId: null,
        savedSnapshot: '',
        saving: false,
        previewing: false,
        uploading: null, // 'background' | 'image' | 'signature' | 'logo'
        errors: [],
        errorIds: [],
        toast: '',
        toastTimer: null,
        dragging: false,
        guides: { v: false, h: false },
        guideTimer: null,
        historyOpen: false,
        leaving: false,
        swatches: [],

        init() {
            this.savedSnapshot = this.snapshot();
            this.swatches = [
                ['Ink', cssHex('ink')],
                ['Primary', cssHex('primary')],
                ['Secondary', cssHex('secondary')],
                ['Accent', cssHex('accent')],
                ['Black', '#000000'],
                ['Grey', '#555555'],
            ].filter(([, value]) => value).map(([label, value]) => ({ label, value }));

            window.addEventListener('beforeunload', (e) => {
                if (this.dirty && !this.leaving) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
            if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => this.refitAll());
        },

        // ---- Derived state -------------------------------------------------------------

        get pageW() {
            const [w, h] = this.pageSizes[this.pageSize] || this.pageSizes.A4;
            return this.orientation === 'landscape' ? h : w;
        },
        get pageH() {
            const [w, h] = this.pageSizes[this.pageSize] || this.pageSizes.A4;
            return this.orientation === 'landscape' ? w : h;
        },
        get selected() {
            return this.elements.find((el) => el.id === this.selectedId) || null;
        },
        get dirty() {
            return this.snapshot() !== this.savedSnapshot;
        },
        get atLimit() {
            return this.elements.length >= this.limits.elements;
        },
        get backgroundUrl() {
            return this.assetUrl(this.backgroundAssetId);
        },
        get readout() {
            const el = this.selected;
            return el ? `x ${this.fmt(el.x)} mm · y ${this.fmt(el.y)} mm · ${this.fmt(el.w)} × ${this.fmt(el.h)} mm` : '';
        },

        layout() {
            return {
                page_size: this.pageSize,
                orientation: this.orientation,
                background_asset_id: this.backgroundAssetId,
                elements: this.elements,
            };
        },
        snapshot() {
            return JSON.stringify(this.layout());
        },
        fmt(n) {
            return String(round1(finite(n)));
        },
        isText(el) {
            return !!el && TEXT_TYPES.includes(el.type);
        },
        hasFaces(el) {
            return !!el && !NO_FACES.includes(el.style.font);
        },
        fieldLabel(key) {
            return (this.fields.find((f) => f.key === key) || {}).label || key;
        },
        asset(id) {
            return id ? this.assets.find((a) => a.id === Number(id)) || null : null;
        },
        assetUrl(id) {
            const a = this.asset(id);
            return a ? a.url : null;
        },
        assetsFor(type) {
            return this.assets.filter((a) => (ASSET_TYPES[type] || []).includes(a.type));
        },
        // ---- Signatures: "department" (own image, name, title) or the college "principal" ----
        isPrincipal(el) {
            return !!el && el.type === 'signature' && el.source === 'principal';
        },
        sigUrl(el) {
            return this.isPrincipal(el) ? this.principal.url : this.assetUrl(el.asset_id);
        },
        sigName(el) {
            return this.isPrincipal(el) ? this.principal.name : el.name;
        },
        sigTitle(el) {
            return this.isPrincipal(el) ? this.principal.title : el.title;
        },
        setSource(el, source) {
            if (!el || el.type !== 'signature' || (el.source || 'department') === source) return;
            if (source === 'principal') {
                // The Principal element keeps no image, name or title of its own.
                delete el.asset_id;
                delete el.name;
                delete el.title;
                el.source = 'principal';
            } else {
                el.source = 'department';
                el.asset_id = null;
                el.name = '';
                el.title = HOD_TITLE;
            }
        },
        fill(sentence) {
            return String(sentence || '').replace(/\{([a-z_]+)\}/g, (m, key) =>
                this.fields.some((f) => f.key === key) && key in this.values ? this.values[key] : m);
        },
        displayText(el) {
            if (el.type === 'text') return el.text || '';
            if (el.type === 'sentence') return this.fill(el.text);
            if (el.type === 'field') return this.values[el.field] ?? '';
            return '';
        },
        layerLabel(el) {
            const cut = (s) => (s.length > 26 ? s.slice(0, 25) + '…' : s);
            switch (el.type) {
                case 'text': return cut((el.text || '').replace(/\s+/g, ' ').trim() || 'Empty text');
                case 'field': return this.fieldLabel(el.field);
                case 'sentence': return cut((el.text || '').replace(/\s+/g, ' ').trim() || 'Empty sentence');
                case 'image': return cut(this.asset(el.asset_id)?.type === 'logo' ? 'Logo' : this.asset(el.asset_id)?.original_name || 'Image (none chosen)');
                case 'signature': return this.isPrincipal(el) ? 'Principal (college)' : cut(el.name || el.title || 'Signature');
                case 'qr': return 'QR code';
                default: return el.type;
            }
        },

        // ---- Canvas styles (mirror resources/views/components/certificate-canvas.blade.php) ----

        boxStyle(el) {
            return `left: ${num((el.x / this.pageW) * 100)}%; top: ${num((el.y / this.pageH) * 100)}%; `
                + `width: ${num((el.w / this.pageW) * 100)}%; height: ${num((el.h / this.pageH) * 100)}%;`;
        },
        innerStyle(el) {
            return Number(el.rotation) === 90
                ? `left: 100%; top: 0; width: ${num((el.h / el.w) * 100)}%; height: ${num((el.w / el.h) * 100)}%; transform-origin: 0 0; transform: rotate(90deg);`
                : 'left: 0; top: 0; width: 100%; height: 100%;';
        },
        textStyle(style, factor = 1, align = null, bold = null) {
            const s = { ...STYLE_DEFAULTS, ...style };
            const faces = !NO_FACES.includes(s.font);
            const color = /^#[0-9A-Fa-f]{6}$/.test(s.color) ? s.color : '#000000';
            const size = (finite(s.size, 16) * factor * PT_TO_MM / this.pageW) * 100;
            return `font-family: ${FAMILIES[s.font] || FAMILIES.sans}; font-size: calc(${num(size)}cqw * var(--fit, 1)); color: ${color}; `
                + `font-weight: ${faces && (bold ?? s.bold) ? 'bold' : 'normal'}; font-style: ${faces && s.italic ? 'italic' : 'normal'}; `
                + `text-align: ${align || s.align}; line-height: 1.2;`;
        },
        // Re-fit a text node whenever its element or the page changes (used with x-effect).
        refit(el, node) {
            JSON.stringify(el);
            void this.pageW;
            this.$nextTick(() => fitText(node));
        },
        refitAll() {
            this.$root.querySelectorAll('[data-fit]').forEach(fitText);
        },

        // ---- Elements --------------------------------------------------------------------

        uid() {
            let id;
            do {
                id = 'el_' + Math.random().toString(36).slice(2, 10);
            } while (this.elements.some((el) => el.id === id));
            return id;
        },
        make(type, w, h, style, extra) {
            w = Math.min(w, this.pageW);
            h = Math.min(h, this.pageH);
            return {
                id: this.uid(), type,
                x: Math.round((this.pageW - w) / 2), y: Math.round((this.pageH - h) / 2), w, h,
                rotation: 0,
                style: { ...STYLE_DEFAULTS, ...style },
                ...extra,
            };
        },
        push(el) {
            if (this.atLimit) {
                this.errors = [`A template can have at most ${this.limits.elements} elements.`];
                return null;
            }
            this.clampEl(el);
            this.elements.push(el);
            this.selectedId = el.id;
            return el;
        },
        add(type) {
            const presets = {
                text: [120, 14, { font: 'serif', size: 20 }, { text: 'Your text' }],
                field: [150, 16, { font: 'serif', size: 24 }, { field: 'student_name' }],
                sentence: [200, 24, { font: 'serif', size: 14 }, { text: 'This is to certify that {student_name} has completed {course_title}.' }],
                image: [40, 40, {}, { asset_id: null }],
                signature: [60, 30, { size: 11 }, { source: 'department', asset_id: null, name: 'Full name', title: 'Designation' }],
                qr: [27, 27, {}, {}],
            };
            const [w, h, style, extra] = presets[type];
            this.push(this.make(type, w, h, style, extra));
        },
        async addLogo() {
            if (this.uploading) return;
            if (this.atLimit) {
                this.errors = [`A template can have at most ${this.limits.elements} elements.`];
                return;
            }
            this.uploading = 'logo';
            this.errors = [];
            try {
                const res = await this.request(this.urls.logo, JSON.stringify({ department_id: this.departmentId }), { 'Content-Type': 'application/json' });
                if (!res.ok) return await this.fail(res);
                const asset = await res.json();
                this.assets.unshift({ ...asset, type: 'logo', original_name: asset.original_name || 'Department logo' });
                this.push(this.make('image', 30, 30, {}, { asset_id: asset.id }));
            } catch {
                this.offline();
            } finally {
                this.uploading = null;
            }
        },
        select(id) {
            this.selectedId = id;
        },
        duplicate() {
            const el = this.selected;
            if (!el) return;
            const copy = JSON.parse(JSON.stringify(el));
            copy.id = this.uid();
            copy.x = el.x + 5;
            copy.y = el.y + 5;
            this.push(copy);
        },
        remove() {
            const i = this.elements.findIndex((el) => el.id === this.selectedId);
            if (i === -1) return;
            this.elements.splice(i, 1);
            this.selectedId = null;
        },
        moveLayer(i, dir) {
            const j = i + dir;
            if (j < 0 || j >= this.elements.length) return;
            const [el] = this.elements.splice(i, 1);
            this.elements.splice(j, 0, el);
        },

        // Keep the box on the page, at least MIN_BOX_MM, in tenths of a millimetre.
        clampEl(el) {
            if (!el || !el.type) return;
            el.w = round1(clamp(finite(el.w, MIN_BOX_MM), MIN_BOX_MM, this.pageW));
            el.h = round1(clamp(finite(el.h, MIN_BOX_MM), MIN_BOX_MM, this.pageH));
            el.x = round1(clamp(finite(el.x), 0, this.pageW - el.w));
            el.y = round1(clamp(finite(el.y), 0, this.pageH - el.h));
            if (el.style) {
                el.style.size = round1(clamp(finite(el.style.size, 16), this.limits.minSize, this.limits.maxSize));
            }
        },
        setRotation(el, r) {
            if (Number(el.rotation) === r) return;
            // The box is the on-page footprint: turning the content swaps its width and height.
            [el.w, el.h] = [el.h, el.w];
            el.rotation = r;
            this.clampEl(el);
        },
        setPage(size, orientation) {
            this.pageSize = size;
            this.orientation = orientation;
            this.elements.forEach((el) => this.clampEl(el));
        },
        stepSize(delta) {
            const el = this.selected;
            if (!el) return;
            el.style.size = round1(clamp(finite(el.style.size, 16) + delta, this.limits.minSize, this.limits.maxSize));
        },
        setColor(value) {
            if (this.selected && /^#[0-9A-Fa-f]{6}$/.test(value)) this.selected.style.color = value.toUpperCase();
        },
        setFont(font) {
            const el = this.selected;
            el.style.font = font;
            if (NO_FACES.includes(font)) {
                el.style.bold = false;
                el.style.italic = false;
            }
        },
        insertPlaceholder(key) {
            const el = this.selected;
            const ta = this.$refs.sentence;
            if (!el || !ta) return;
            const token = `{${key}}`;
            const text = el.text || '';
            const start = ta.selectionStart ?? text.length;
            const end = ta.selectionEnd ?? text.length;
            el.text = text.slice(0, start) + token + text.slice(end);
            this.$nextTick(() => {
                ta.focus();
                ta.setSelectionRange(start + token.length, start + token.length);
            });
        },

        // ---- Pointer: move and resize --------------------------------------------------

        startDrag(e, el, mode) {
            if (e.button !== 0) return;
            e.preventDefault();
            this.select(el.id);
            const rect = this.$refs.page.getBoundingClientRect();
            const k = this.pageW / rect.width; // mm per CSS pixel
            const start = { px: e.clientX, py: e.clientY, x: el.x, y: el.y, w: el.w, h: el.h };
            let moved = false;

            const move = (ev) => {
                if (!moved && Math.abs(ev.clientX - start.px) < 3 && Math.abs(ev.clientY - start.py) < 3) return;
                moved = true;
                this.dragging = true;
                const dx = (ev.clientX - start.px) * k;
                const dy = (ev.clientY - start.py) * k;
                if (mode === 'move') {
                    let x = clamp(Math.round((start.x + dx) / SNAP_MM) * SNAP_MM, 0, this.pageW - el.w);
                    let y = clamp(Math.round((start.y + dy) / SNAP_MM) * SNAP_MM, 0, this.pageH - el.h);
                    this.guides.v = Math.abs(x + el.w / 2 - this.pageW / 2) <= GUIDE_MM;
                    this.guides.h = Math.abs(y + el.h / 2 - this.pageH / 2) <= GUIDE_MM;
                    if (this.guides.v) x = this.pageW / 2 - el.w / 2;
                    if (this.guides.h) y = this.pageH / 2 - el.h / 2;
                    el.x = round1(x);
                    el.y = round1(y);
                } else {
                    const right = clamp(Math.round(start.x + start.w + dx), start.x + MIN_BOX_MM, this.pageW);
                    const bottom = clamp(Math.round(start.y + start.h + dy), start.y + MIN_BOX_MM, this.pageH);
                    el.w = round1(right - start.x);
                    el.h = round1(bottom - start.y);
                    this.guides.v = false;
                    this.guides.h = false;
                }
            };
            const up = () => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', up);
                window.removeEventListener('pointercancel', up);
                this.dragging = false;
                this.guides = { v: false, h: false };
            };
            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up);
            window.addEventListener('pointercancel', up);
        },

        nudge(dx, dy) {
            const el = this.selected;
            el.x = round1(clamp(el.x + dx, 0, this.pageW - el.w));
            el.y = round1(clamp(el.y + dy, 0, this.pageH - el.h));
            this.guides = {
                v: Math.abs(el.x + el.w / 2 - this.pageW / 2) < 0.05,
                h: Math.abs(el.y + el.h / 2 - this.pageH / 2) < 0.05,
            };
            clearTimeout(this.guideTimer);
            this.guideTimer = setTimeout(() => (this.guides = { v: false, h: false }), 900);
        },

        onKey(e) {
            if (!this.$refs.page || this.$refs.page.offsetParent === null) return; // designer hidden (< lg)
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                e.preventDefault();
                this.save();
                return;
            }
            if (e.target.closest('input, textarea, select, [contenteditable="true"]')) return;
            if (!this.selected) return;
            const step = e.shiftKey ? 5 : 1;
            const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
            if (moves[e.key]) {
                e.preventDefault();
                this.nudge(...moves[e.key]);
            } else if (e.key === 'Delete' || e.key === 'Backspace') {
                e.preventDefault();
                this.remove();
            } else if (e.key === 'Escape') {
                this.selectedId = null;
            } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'd') {
                e.preventDefault();
                this.duplicate();
            }
        },

        // ---- Server ----------------------------------------------------------------------

        request(url, body, headers = {}) {
            return fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    ...headers,
                },
                body,
            });
        },
        postLayout(url) {
            return this.request(url, JSON.stringify(this.layout()), { 'Content-Type': 'application/json' });
        },

        // Show a failed response in the alert above the canvas and select the first offending element.
        async fail(res) {
            const messages = {
                403: 'You no longer have access to this template.',
                413: 'That file is too large.',
                419: 'Your session has expired. Copy anything you need, then reload the page.',
                429: 'Too many previews in a minute. Wait a moment and try again.',
            };
            if (res.status !== 422) {
                this.errors = [messages[res.status] || 'Something went wrong on the server. Try again.'];
                return null;
            }
            let data = {};
            try {
                data = await res.json();
            } catch { /* not JSON */ }
            const errors = data.errors || {};
            this.errors = Object.values(errors).flat();
            if (!this.errors.length) this.errors = [data.message || 'Please check the design and try again.'];

            const ids = [];
            Object.keys(errors).forEach((key) => {
                const m = key.match(/^elements\.(\d+)\./);
                const el = m ? this.elements[Number(m[1])] : null;
                if (el && !ids.includes(el.id)) ids.push(el.id);
            });
            this.errorIds = ids;
            if (ids.length) this.selectedId = ids[0];
            return null;
        },
        offline() {
            this.errors = ['Could not reach the server. Check your connection and try again.'];
        },

        async save() {
            if (this.saving) return;
            this.saving = true;
            this.errors = [];
            this.errorIds = [];
            const snapshot = this.snapshot();
            try {
                const res = await this.postLayout(this.urls.save);
                if (!res.ok) return await this.fail(res);
                const data = await res.json();
                this.version = data.version;
                this.savedSnapshot = snapshot;
                this.versions.unshift({ version: data.version, date: 'Just now', author: this.me });
                this.showToast(`Saved as version ${data.version}`);
            } catch {
                this.offline();
            } finally {
                this.saving = false;
            }
        },

        async preview() {
            if (this.previewing) return;
            // Open the tab now, while the click still counts as a user action, then point it at the PDF.
            const tab = window.open('', '_blank');
            if (tab) {
                tab.document.title = 'Rendering…';
                tab.document.body.style.font = '16px system-ui, sans-serif';
                tab.document.body.textContent = 'Rendering the certificate preview…';
            }
            this.previewing = true;
            this.errors = [];
            this.errorIds = [];
            try {
                const res = await this.postLayout(this.urls.preview);
                if (!res.ok) {
                    tab?.close();
                    return await this.fail(res);
                }
                const url = URL.createObjectURL(await res.blob());
                if (tab) tab.location.href = url;
                else window.open(url, '_blank');
                setTimeout(() => URL.revokeObjectURL(url), 60000);
            } catch {
                tab?.close();
                this.offline();
            } finally {
                this.previewing = false;
            }
        },

        async upload(file, type) {
            if (!file) return null;
            if (!['image/png', 'image/jpeg'].includes(file.type)) {
                this.errors = ['Upload a PNG or JPG image.'];
                return null;
            }
            if (file.size > MAX_UPLOAD_BYTES) {
                this.errors = ['Images must be 5 MB or smaller.'];
                return null;
            }
            const form = new FormData();
            form.append('file', file);
            form.append('type', type);
            form.append('department_id', this.departmentId);
            this.uploading = type;
            this.errors = [];
            try {
                const res = await this.request(this.urls.upload, form);
                if (!res.ok) return await this.fail(res);
                const asset = await res.json();
                this.assets.unshift(asset);
                return asset;
            } catch {
                this.offline();
                return null;
            } finally {
                this.uploading = null;
            }
        },
        async uploadBackground(input) {
            const asset = await this.upload(input.files[0], 'background');
            input.value = '';
            if (asset) this.backgroundAssetId = asset.id;
        },
        async uploadFor(input) {
            const el = this.selected;
            if (!el) return;
            const type = el.type === 'signature' ? 'signature' : 'image';
            const asset = await this.upload(input.files[0], type);
            input.value = '';
            if (asset) el.asset_id = asset.id;
        },

        confirmRestore(e, version) {
            if (this.dirty && !window.confirm(`Restoring version ${version} discards your unsaved changes. Continue?`)) {
                e.preventDefault();
                return;
            }
            this.leaving = true;
        },

        showToast(message) {
            this.toast = message;
            clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(() => (this.toast = ''), 4000);
        },
    };
}
