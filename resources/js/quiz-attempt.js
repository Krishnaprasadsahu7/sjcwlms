// Quiz attempt page: autosave, the countdown and the submit confirm.
// The form is a plain POST form, so the page still works without this script. The server
// grades, times and sanitises everything; this never knows the correct answers.

const AUTOSAVE_MS = 20000; // a save every 20 s while there are unsaved changes
const DEBOUNCE_MS = 1500; // and shortly after the student stops changing answers

function formatClock(seconds) {
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = String(seconds % 60).padStart(2, '0');
    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
}

export default function quizAttempt() {
    return {
        answered: {}, // question id => bool
        answeredCount: 0,
        unanswered: 0,
        progress: 0,
        status: 'idle', // idle | saving | saved | offline | expired
        confirmOpen: false,
        timeUp: false,
        expired: false, // the session ended: saves and submits would fail until a reload
        submitting: false,
        remaining: Infinity, // seconds; Infinity when untimed
        clock: '',
        announce: '',

        form: null,
        url: '',
        deadline: null, // expiry on this device's clock
        dirty: false,
        saving: false,
        pending: false,
        debounce: null,
        autosave: null,
        ticker: null,
        onHidden: null,

        init() {
            this.form = this.$el;
            const data = this.form.dataset;
            this.url = data.saveUrl;

            if (data.expiresAt) {
                // Count down from the server's expiry, corrected for this device's clock being off.
                const skew = Number(data.serverNow) - Date.now();
                this.deadline = Number(data.expiresAt) - skew;
                this.tick();
                this.ticker = setInterval(() => this.tick(), 1000);
            }

            this.refresh();
            this.autosave = setInterval(() => {
                if (this.dirty && !this.expired) this.save();
            }, AUTOSAVE_MS);
            this.onHidden = () => {
                if (document.visibilityState === 'hidden' && this.dirty) this.save(true);
            };
            document.addEventListener('visibilitychange', this.onHidden);
        },

        destroy() {
            clearInterval(this.ticker);
            clearInterval(this.autosave);
            clearTimeout(this.debounce);
            document.removeEventListener('visibilitychange', this.onHidden);
        },

        // Reads the answers straight from the form controls.
        collect() {
            const answers = {};
            const answered = {};
            this.form.querySelectorAll('[data-question]').forEach((card) => {
                const id = card.dataset.question;
                if (card.dataset.type === 'fill_blank') {
                    const values = [...card.querySelectorAll('input[data-blank]')].map((i) => i.value);
                    answers[id] = values;
                    answered[id] = values.some((v) => v.trim() !== '');
                } else {
                    const ids = [...card.querySelectorAll('input:checked')].map((i) => i.value);
                    answers[id] = ids;
                    answered[id] = ids.length > 0;
                }
            });
            return { answers, answered };
        },

        refresh() {
            const { answered } = this.collect();
            const total = Object.keys(answered).length;
            this.answered = answered;
            this.answeredCount = Object.values(answered).filter(Boolean).length;
            this.unanswered = total - this.answeredCount;
            this.progress = total ? Math.round((this.answeredCount / total) * 100) : 0;
        },

        changed() {
            if (this.submitting) return;
            this.refresh();
            this.dirty = true;
            clearTimeout(this.debounce);
            this.debounce = setTimeout(() => this.save(), DEBOUNCE_MS);
        },

        async save(keepalive = false) {
            if (this.submitting || this.expired) return;
            if (this.saving) {
                this.pending = true; // save again once the current request finishes
                return;
            }
            const { answers } = this.collect();
            this.saving = true;
            this.dirty = false;
            this.status = 'saving';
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
                    body: JSON.stringify({ answers }),
                    keepalive,
                });
                if (res.ok) {
                    this.status = 'saved';
                } else if (res.status === 419 || res.status === 401) {
                    // Signed out or CSRF token expired: retrying cannot succeed, so stop and say so.
                    this.expired = true;
                    this.status = 'expired';
                    this.announce = 'Your session expired. Reload the page to keep your answers.';
                } else if (res.status === 409 || res.status === 423) {
                    // Submitted in another tab or timed out (409), or the course has ended (423):
                    // reloading lands on the result, or on the course page that says why.
                    this.submitting = true;
                    window.location.reload();
                } else {
                    this.dirty = true;
                    this.status = 'offline';
                }
            } catch (e) {
                this.dirty = true;
                this.status = 'offline';
            } finally {
                this.saving = false;
                if (this.pending && !this.submitting) {
                    this.pending = false;
                    this.save();
                }
            }
        },

        tick() {
            this.remaining = Math.max(0, Math.round((this.deadline - Date.now()) / 1000));
            this.clock = formatClock(this.remaining);
            if (this.remaining === 300) this.announce = '5 minutes left';
            if (this.remaining === 60) this.announce = '1 minute left';
            if (this.remaining <= 0 && !this.timeUp) {
                this.timeUp = true;
                this.confirmOpen = false;
                clearInterval(this.ticker);
                if (this.expired) {
                    // Posting would only hit an expired-session error; the server grades the saved answers.
                    this.announce = "Time's up. Your last saved answers will be graded.";
                    return;
                }
                this.announce = "Time's up, submitting your answers";
                this.submitNow();
            }
        },

        openConfirm() {
            if (this.submitting) return;
            this.refresh();
            this.confirmOpen = true;
            this.$nextTick(() => this.$refs.confirmSubmit?.focus());
        },

        submitNow() {
            this.submitting = true;
            clearTimeout(this.debounce);
            // Native submit: no confirm and no submit handlers in the way.
            HTMLFormElement.prototype.submit.call(this.form);
        },
    };
}
