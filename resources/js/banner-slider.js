// Landing page banner slider: auto-advances every 6 s, pauses while hovered or focused,
// and never auto-advances when the visitor prefers reduced motion.
export default (count) => ({
    count,
    current: 0,
    timer: null,
    paused: false,

    init() {
        this.resume();
    },

    reducedMotion() {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    },

    resume() {
        this.paused = false;
        this.stop();
        if (this.count < 2 || this.reducedMotion()) return;
        this.timer = setInterval(() => {
            if (!this.paused) this.next();
        }, 6000);
    },

    pause() {
        this.paused = true;
        this.stop();
    },

    stop() {
        if (this.timer) clearInterval(this.timer);
        this.timer = null;
    },

    destroy() {
        this.stop();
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
