// Lesson player: records which seconds of the video were actually played and reports them.
// The server merges, caps and plausibility-checks every report; this only collects intervals.
import { loadApi } from './youtube-duration';

const SAMPLE_MS = 1000;
const MAX_JUMP = 3; // seconds between samples still treated as continuous playback
const MAX_BATCH = 50; // the server accepts at most 50 intervals per heartbeat

export default function watchTracker() {
    return {
        percent: 0,
        completed: false,
        toast: false,
        error: '',

        // Custom controls (YouTube's own control bar is turned off).
        ready: false,
        playing: false,
        ended: false,
        started: false, // until first play, and whenever paused/ended, our own cover is shown instead of the player
        muted: false,
        rate: 1,
        time: 0,
        duration: 0,
        ticker: null,

        player: null,
        buffer: [], // unsent [start, end] intervals
        current: null, // the interval being extended while playing (also in buffer)
        lastTime: null,
        sampler: null,
        heartbeat: null,
        sending: false,
        locked: false, // the server answered 423: a lesson quiz gate locks this lesson
        onHidden: null,

        init() {
            const data = this.$el.dataset;
            this.url = data.progressUrl;
            this.percent = Number(data.percent) || 0;
            this.completed = data.completed === '1';
            const seconds = Math.max(15, Number(data.heartbeatSeconds) || 15);

            loadApi()
                .then((YT) => {
                    this.player = new YT.Player(this.$refs.player, {
                        videoId: data.videoId,
                        width: '100%',
                        height: '100%',
                        playerVars: {
                            controls: 0, // hide YouTube's control bar; ours is below the video
                            disablekb: 1,
                            fs: 0,
                            rel: 0,
                            iv_load_policy: 3,
                            modestbranding: 1,
                            playsinline: 1,
                        },
                        events: {
                            onReady: () => {
                                this.ready = true;
                                this.duration = Number(this.player.getDuration()) || 0;
                            },
                            onStateChange: (e) => this.onState(e.data),
                            onError: () => {
                                this.error = 'YouTube cannot play this video right now.';
                            },
                        },
                    });
                })
                .catch((e) => {
                    this.error = e.message;
                });

            this.heartbeat = setInterval(() => this.send(), seconds * 1000);
            this.onHidden = () => {
                if (document.visibilityState === 'hidden') {
                    if (this.sampler) this.sample();
                    this.send();
                }
            };
            document.addEventListener('visibilitychange', this.onHidden);
            this.ticker = setInterval(() => this.tick(), 250);
        },

        destroy() {
            clearInterval(this.ticker);
            clearInterval(this.heartbeat);
            this.stopSampling();
            document.removeEventListener('visibilitychange', this.onHidden);
        },

        tick() {
            if (!this.ready) return;
            this.time = Number(this.player.getCurrentTime()) || 0;
            if (!this.duration) this.duration = Number(this.player.getDuration()) || 0;
        },

        togglePlay() {
            if (!this.ready) return;
            if (this.playing) {
                this.player.pauseVideo();
                return;
            }
            if (this.ended) this.player.seekTo(0, true); // replay from the start
            this.player.playVideo();
        },

        toggleMute() {
            if (!this.ready) return;
            this.muted ? this.player.unMute() : this.player.mute();
            this.muted = !this.muted;
        },

        setRate(value) {
            this.rate = Math.min(2, Number(value) || 1); // the server allows up to 2x real time
            if (this.ready) this.player.setPlaybackRate(this.rate);
        },

        fullscreen() {
            const el = this.$refs.frame;
            if (document.fullscreenElement) document.exitFullscreen();
            else el?.requestFullscreen?.();
        },

        clock(seconds) {
            const s = Math.max(0, Math.floor(seconds));
            return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
        },

        onState(state) {
            const S = window.YT.PlayerState;
            this.playing = state === S.PLAYING || state === S.BUFFERING;
            this.ended = state === S.ENDED;
            if (this.playing) this.started = true;
            if (state === S.PLAYING) {
                this.startSampling();
                return;
            }
            if (this.sampler) this.sample();
            this.stopSampling();
            if (state === S.PAUSED || state === S.ENDED) this.send();
        },

        startSampling() {
            if (this.sampler) return;
            // A fresh run (after a pause, buffering or seek) always opens a new interval.
            this.lastTime = null;
            this.current = null;
            this.sample();
            this.sampler = setInterval(() => this.sample(), SAMPLE_MS);
        },

        stopSampling() {
            clearInterval(this.sampler);
            this.sampler = null;
            this.current = null;
            this.lastTime = null;
        },

        sample() {
            if (!this.player || typeof this.player.getCurrentTime !== 'function') return;
            const t = Number(this.player.getCurrentTime()) || 0;
            const jump = this.lastTime === null ? null : t - this.lastTime;
            if (this.current && jump !== null && jump >= 0 && jump <= MAX_JUMP) {
                this.current[1] = t;
            } else {
                this.current = [t, t];
                this.buffer.push(this.current);
            }
            this.lastTime = t;
        },

        // Takes up to MAX_BATCH non-empty intervals out of the buffer. Playback that is still
        // running continues in a new interval starting where the sent one ended.
        takeBatch() {
            const ready = this.buffer.filter((i) => i[1] > i[0]).map((i) => [i[0], i[1]]);
            const batch = ready.slice(0, MAX_BATCH);
            this.buffer = ready.slice(MAX_BATCH);
            if (this.current) {
                this.current = [this.current[1], this.current[1]];
                this.buffer.push(this.current);
            }
            return batch;
        },

        async send() {
            if (this.sending || this.locked) return;
            const intervals = this.takeBatch();
            if (!intervals.length) return;
            this.sending = true;
            const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
            try {
                const res = await fetch(this.url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ intervals }),
                    keepalive: true,
                });
                if (res.ok) {
                    this.apply(await res.json());
                } else if (res.status === 423) {
                    // Locked by a lesson quiz gate: stop for good, nothing will be accepted on this page.
                    const data = await res.json().catch(() => ({}));
                    this.lock(data.message || 'This lesson is locked.');
                } else if (res.status !== 422) {
                    this.requeue(intervals); // 422 means the server refused them: drop
                }
            } catch (e) {
                this.requeue(intervals);
            } finally {
                this.sending = false;
            }
        },

        lock(message) {
            this.locked = true;
            this.buffer = [];
            clearInterval(this.heartbeat);
            this.stopSampling();
            if (this.ready && this.playing) this.player.pauseVideo();
            this.error = message;
        },

        requeue(intervals) {
            this.buffer = intervals.concat(this.buffer);
        },

        apply(data) {
            this.percent = Number(data.percent) || 0;
            if (data.completed && !this.completed) {
                this.completed = true;
                this.toast = true;
                setTimeout(() => (this.toast = false), 4000);
            }
        },
    };
}
