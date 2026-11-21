// Reads a pasted YouTube link's length through the IFrame Player API, so admins never type it.
// loadApi() is shared with watch-tracker.js so the API script loads once per page.
let apiPromise = null;

export function loadApi() {
    if (window.YT && window.YT.Player) return Promise.resolve(window.YT);
    if (apiPromise) return apiPromise;
    apiPromise = new Promise((resolve, reject) => {
        const previous = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
            if (typeof previous === 'function') previous();
            resolve(window.YT);
        };
        const tag = document.createElement('script');
        tag.src = 'https://www.youtube.com/iframe_api';
        tag.onerror = () => {
            apiPromise = null;
            reject(new Error('YouTube could not be reached.'));
        };
        document.head.appendChild(tag);
    });
    return apiPromise;
}

export function parseYouTubeId(raw) {
    let value = (raw || '').trim();
    if (!value) return null;
    if (!/^[a-z][a-z0-9+.-]*:\/\//i.test(value)) value = 'https://' + value;
    let url;
    try {
        url = new URL(value);
    } catch (e) {
        return null;
    }
    // Mirrors App\Support\YouTubeUrl::parseId exactly, so the editor never previews a link the server rejects.
    if (!['http:', 'https:'].includes(url.protocol)) return null;
    const host = url.hostname;
    let id = null;
    if (host === 'youtu.be') {
        id = url.pathname.replace(/^\/+|\/+$/g, '');
    } else if (['youtube.com', 'www.youtube.com', 'm.youtube.com'].includes(host)) {
        const match = url.pathname.match(/^\/(?:shorts|embed|live)\/([^/?]+)/);
        if (url.pathname === '/watch') id = url.searchParams.get('v');
        else if (match) id = match[1];
    }
    return id && /^[A-Za-z0-9_-]{11}$/.test(id) ? id : null;
}

export function formatDuration(total) {
    const h = Math.floor(total / 3600);
    const m = Math.floor((total % 3600) / 60);
    const s = total % 60;
    const pad = (n) => String(n).padStart(2, '0');
    return h ? `${h}:${pad(m)}:${pad(s)}` : `${m}:${pad(s)}`;
}

export default function lessonVideo(initial = {}) {
    return {
        url: initial.url || '',
        duration: initial.duration || '',
        videoId: initial.videoId || null,
        loading: false,
        error: '',
        player: null,
        timer: null,

        init() {
            // An existing lesson keeps its stored length until the link is edited.
            if (this.url && !this.videoId) this.check();
        },

        get lengthLabel() {
            return this.duration ? formatDuration(Number(this.duration)) : '';
        },

        // Called from x-effect: the submit button waits while a pasted link is still being measured.
        syncSubmit() {
            const form = this.$root.closest('form');
            const button = form && form.querySelector('button[type=submit]');
            if (button) {
                button.disabled = this.loading;
                button.classList.toggle('opacity-60', this.loading);
            }
        },

        onInput() {
            clearTimeout(this.timer);
            const id = parseYouTubeId(this.url);
            // Disable submit straight away so a fast click cannot beat the debounce.
            this.loading = !!id && id !== this.videoId;
            this.timer = setTimeout(() => this.check(), 400);
        },

        check() {
            const id = parseYouTubeId(this.url);
            this.error = '';
            this.destroyPlayer();
            if (!this.url.trim()) {
                this.videoId = null;
                this.duration = '';
                this.loading = false;
                return;
            }
            if (!id) {
                this.videoId = null;
                this.duration = '';
                this.loading = false;
                this.error = 'Paste a YouTube video link (youtube.com/watch, youtu.be or shorts)';
                return;
            }
            this.videoId = id;
            this.duration = '';
            this.loading = true;
            loadApi()
                .then((YT) => {
                    if (this.videoId !== id) return;
                    const target = this.$refs.player;
                    target.innerHTML = '<div></div>';
                    this.player = new YT.Player(target.firstChild, {
                        videoId: id,
                        width: '100%',
                        height: '100%',
                        playerVars: { rel: 0, playsinline: 1 },
                        events: {
                            onReady: (e) => this.pollDuration(id, e.target, 0),
                            onError: () => {
                                if (this.videoId !== id) return;
                                this.loading = false;
                                this.duration = '';
                                this.error = 'YouTube cannot play this video. It may be private, removed or not embeddable.';
                            },
                        },
                    });
                })
                .catch((e) => {
                    this.loading = false;
                    this.error = e.message;
                });
        },

        // getDuration() can be 0 for a moment after onReady, so retry briefly.
        pollDuration(id, player, attempt) {
            if (this.videoId !== id) return;
            const seconds = Math.round(player.getDuration());
            if (seconds > 0) {
                this.duration = seconds;
                this.loading = false;
            } else if (attempt < 10) {
                setTimeout(() => this.pollDuration(id, player, attempt + 1), 500);
            } else {
                this.loading = false;
                this.error = 'The video length could not be read. Check the link and try again.';
            }
        },

        destroyPlayer() {
            if (this.player && this.player.destroy) {
                try {
                    this.player.destroy();
                } catch (e) {
                    /* already gone */
                }
            }
            this.player = null;
            if (this.$refs.player) this.$refs.player.innerHTML = '';
        },
    };
}
