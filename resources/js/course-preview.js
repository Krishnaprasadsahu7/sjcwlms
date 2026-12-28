// The public course page: a lesson's "Preview" button plays its video in the player above.
export default () => ({
    title: '',

    init() {
        this.title = this.$refs.title?.textContent ?? '';
    },

    play(button) {
        this.title = button.dataset.title;
        // Set on the element, not bound: a binding would reload the first video when Alpine starts.
        // replace(), not src: src would add a history entry, and Back would step through the videos.
        this.$refs.frame.contentWindow.location.replace(`https://www.youtube-nocookie.com/embed/${button.dataset.video}?autoplay=1&rel=0`);
        const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.$refs.player.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'center' });
    },
});
