// Alpine state for the admin question form (resources/views/admin/quiz/question-form.blade.php).
const MAX_OPTIONS = 6;
const MAX_BLANKS = 10;
const BLANK = /_{3,}/g;

export default function questionForm(initial) {
    return {
        type: initial.type || 'mcq',
        text: initial.text || '',
        allowMultiple: !!initial.allowMultiple,
        options: (initial.options && initial.options.length ? initial.options : [{ text: '', correct: true }, { text: '', correct: false }])
            .map((o) => ({ text: o.text || '', correct: !!o.correct })),
        tf: initial.tf || '',
        blanks: Array.isArray(initial.blanks) ? initial.blanks.map((b) => b || '') : [],
        errors: initial.errors || {},
        maxOptions: MAX_OPTIONS,
        maxBlanks: MAX_BLANKS,

        get blankCount() {
            return (this.text.match(BLANK) || []).length;
        },

        // Blocks to show: one per blank, capped at the server's limit.
        get blankIndexes() {
            const n = Math.min(this.blankCount, MAX_BLANKS);
            while (this.blanks.length < n) this.blanks.push('');
            return Array.from({ length: n }, (_, i) => i);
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
