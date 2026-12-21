// Landing page banner slider: auto-advances every 6 s, pauses while hovered or while focus is
// inside it, stops for good when the visitor presses Pause (WCAG 2.2.2), and never
// auto-advances when the visitor prefers reduced motion.
export default (count) => ({
    count,
    current: 0,
    timer: null,
    hovered: false,
    focused: false,
    stopped: false,

    init() {
        this.stopped = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.sync();
    },

    // Runs the timer only when nothing is holding the slider still.
    sync() {
        const run = this.count > 1 && !this.stopped && !this.hovered && !this.focused;
        if (run && !this.timer) {
            this.timer = setInterval(() => this.next(), 6000);
        } else if (!run && this.timer) {
            clearInterval(this.timer);
            this.timer = null;
        }
    },

    enter() {
        this.hovered = true;
        this.sync();
    },

    leave() {
        this.hovered = false;
        this.sync();
    },

    focusIn() {
        this.focused = true;
        this.sync();
    },

    focusOut(event) {
        // Moving focus between the slider's own buttons keeps it paused.
        this.focused = this.$el.contains(event.relatedTarget);
        this.sync();
    },

    // Pressing Play is an explicit request to run: it overrides the hover and focus pauses
    // (the Play button itself has focus, and the pointer is usually over the slider).
    toggle() {
        this.stopped = !this.stopped;
        if (!this.stopped) {
            this.focused = false;
            this.hovered = false;
        }
        this.sync();
    },

    destroy() {
        if (this.timer) clearInterval(this.timer);
        this.timer = null;
    },

    go(i) {
        this.current = (i + this.count) % this.count;
    },

    next() {
        this.go(this.current + 1);
    },

    prev() {
        this.go(this.current - 1);
    },
});
