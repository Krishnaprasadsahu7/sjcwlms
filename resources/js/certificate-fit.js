// Shrink-to-fit for certificate canvas text, mirroring mPDF's overflow 'auto' in the PDF
// renderer: text keeps its size when it fits its box, otherwise it is scaled down until
// it does. Text nodes carry [data-fit]; their font sizes are calc(… * var(--fit, 1)).
// Font sizes are in cqw, so the factor does not change when the canvas is resized.

const MIN_FIT = 0.2;

function overflows(node, box) {
    return node.scrollHeight > box.clientHeight + 0.5 || node.scrollWidth > box.clientWidth + 0.5;
}

export function fitText(node) {
    const box = node.parentElement;
    if (!box || box.clientHeight === 0) return;
    node.style.setProperty('--fit', '1');
    if (!overflows(node, box)) return;

    let lo = MIN_FIT;
    let hi = 1;
    for (let i = 0; i < 8; i++) {
        const mid = (lo + hi) / 2;
        node.style.setProperty('--fit', String(mid));
        if (overflows(node, box)) hi = mid;
        else lo = mid;
    }
    node.style.setProperty('--fit', String(lo));
}

export function fitAll(root = document) {
    root.querySelectorAll('[data-certificate-canvas] [data-fit]').forEach(fitText);
}

// Static canvases (template thumbnails, certificate pages): fit once laid out and again
// when the web fonts arrive or a canvas first becomes visible.
export function initCertificateFit() {
    const run = () => fitAll();
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
    else run();
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(run);

    if ('ResizeObserver' in window) {
        const seen = new WeakMap();
        const ro = new ResizeObserver((entries) => {
            entries.forEach((e) => {
                const w = Math.round(e.contentRect.width);
                if (w > 0 && seen.get(e.target) !== w) {
                    seen.set(e.target, w);
                    e.target.querySelectorAll('[data-fit]').forEach(fitText);
                }
            });
        });
        const observe = () => document.querySelectorAll('[data-certificate-canvas]').forEach((c) => ro.observe(c));
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', observe);
        else observe();
    }
}
