// Delegated replacements for inline on* handlers (so a Content-Security-Policy can forbid them).
//   <form data-confirm="Message">      asks before submitting
//   <select data-autosubmit>           submits its form on change
//   <select data-navigate>             goes to the selected same-origin URL on change
document.addEventListener('submit', (event) => {
    const message = event.target instanceof Element ? event.target.getAttribute('data-confirm') : null;
    if (message !== null && !window.confirm(message)) {
        event.preventDefault();
    }
});

document.addEventListener('change', (event) => {
    const select = event.target;
    if (!(select instanceof HTMLSelectElement)) {
        return;
    }
    if (select.hasAttribute('data-autosubmit') && select.form) {
        select.form.requestSubmit();
    } else if (select.hasAttribute('data-navigate')) {
        try {
            const url = new URL(select.value, window.location.href);
            if (url.origin === window.location.origin) {
                window.location.assign(url.href);
            }
        } catch {
            // not a URL: ignore
        }
    }
});
