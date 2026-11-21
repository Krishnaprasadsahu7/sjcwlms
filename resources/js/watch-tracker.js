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

        player: null,
        buffer: [], // unsent [start, end] intervals
        current: null, // the interval being extended while playing (also in buffer)
        lastTime: null,
        sampler: null,
        heartbeat: null,
        sending: false,
        onHidden: null,

        init() {
            const data = this.$el.dataset;
            this.url = data.progressUrl;
            this.percent = Number(data.percent) || 0;
            this.completed = data.completed === '1';
            const seconds = Math.max(5, Number(data.heartbeatSeconds) || 15);

            loadApi()
                .then((YT) => {
                    this.player = new YT.Player(this.$refs.player, {
                        videoId: data.videoId,
                        width: '100%',
                        height: '100%',
                        playerVars: { rel: 0, modestbranding: 1, playsinline: 1 },
                        events: {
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
        },

        destroy() {
            clearInterval(this.heartbeat);
            this.stopSampling();
            document.removeEventListener('visibilitychange', this.onHidden);
        },

        onState(state) {
            const S = window.YT.PlayerState;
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
            if (this.sending) return;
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
                } else if (res.status !== 422) {
                    this.requeue(intervals); // 422 means the server refused them: drop
                }
            } catch (e) {
                this.requeue(intervals);
            } finally {
                this.sending = false;
            }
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
