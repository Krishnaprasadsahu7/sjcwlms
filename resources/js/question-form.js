// Alpine state for the admin question form (resources/views/admin/quiz/question-form.blade.php).
const MAX_OPTIONS = 6;
const MAX_BLANKS = 10;
const BLANK = /_{3,}/g;

function countBlanks(text) {
    return ((text || '').match(BLANK) || []).length;
}

// Grow the answers list to cover every blank. It never shrinks, so an answer comes back
// if its blank is removed and typed again.
function padBlanks(blanks, text) {
    const n = Math.min(countBlanks(text), MAX_BLANKS);
    while (blanks.length < n) blanks.push('');
    return blanks;
}

export default function questionForm(initial) {
    const text = initial.text || '';
    const blanks = padBlanks(Array.isArray(initial.blanks) ? initial.blanks.map((b) => b || '') : [], text);

    return {
        type: initial.type || 'mcq',
        text,
        allowMultiple: !!initial.allowMultiple,
        // A new question starts with nothing marked correct, so the author has to choose.
        options: (initial.options && initial.options.length ? initial.options : [{ text: '', correct: false }, { text: '', correct: false }])
            .map((o) => ({ text: o.text || '', correct: !!o.correct })),
        tf: initial.tf || '',
        blanks,
        loadedBlankCount: countBlanks(text),
        blanksChanged: false,
        errors: initial.errors || {},
        maxOptions: MAX_OPTIONS,
        maxBlanks: MAX_BLANKS,

        init() {
            this.$watch('text', (value) => {
                padBlanks(this.blanks, value);
                if (countBlanks(value) !== this.loadedBlankCount && this.blanks.some((b) => b.trim() !== '')) {
                    this.blanksChanged = true;
                }
            });
        },

        get blankCount() {
            return countBlanks(this.text);
        },

        // Blocks to show: one per blank, capped at the server's limit. Pure: the watcher pads the answers.
        get blankIndexes() {
            return Array.from({ length: Math.min(this.blankCount, MAX_BLANKS) }, (_, i) => i);
        },

        // The question text split around its blanks, for the live preview.
        get parts() {
            return this.text.split(BLANK);
        },

        circled(i) {
            return i < 20 ? String.fromCharCode(0x2460 + i) : `(${i + 1})`;
        },

        letter(i) {
            return String.fromCharCode(65 + i);
        },

        err(key) {
            const messages = this.errors[key];
            return messages && messages.length ? messages[0] : '';
        },

        addOption() {
            if (this.options.length < MAX_OPTIONS) this.options.push({ text: '', correct: false });
        },

        removeOption(i) {
            if (this.options.length > 2) this.options.splice(i, 1);
        },

        // Without "more than one correct answer", ticking one option unticks the others.
        toggleCorrect(i) {
            if (!this.allowMultiple && this.options[i].correct) {
                this.options.forEach((o, j) => { if (j !== i) o.correct = false; });
            }
        },

        onMultipleChange() {
            if (this.allowMultiple) return;
            let seen = false;
            this.options.forEach((o) => {
                if (o.correct && seen) o.correct = false;
                if (o.correct) seen = true;
            });
        },
    };
}
