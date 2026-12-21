@php
    // Self-contained card styles for every error page. Colours read the --c-* theme tokens when the
    // app bundle and /theme.css are loaded (403/404/419/429), and fall back to the built-in default
    // colours (AppearanceDefaults constants, no database) when they are not (500/503, or no Vite manifest).
    $c = \App\Support\Appearance\AppearanceDefaults::DEFAULT_COLOURS;
    $rgb = fn (string $hex) => implode(' ', sscanf($hex, '#%02x%02x%02x'));
    $sans = 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';
@endphp
<style>
    *, *::before, *::after { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body.error-page {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1.5rem 1rem;
        background: rgb(var(--c-page, {{ $rgb($c['page']) }}));
        color: rgb(var(--c-ink, {{ $rgb($c['ink']) }}));
        font-family: var(--font-sans, ui-sans-serif), {!! $sans !!};
        line-height: 1.5;
        -webkit-font-smoothing: antialiased;
    }
    .error-card {
        width: 100%;
        max-width: 28rem;
        padding: 2.5rem 1.75rem;
        border-radius: 1.25rem;
        background: #FFFFFF;
        box-shadow: 0 10px 30px -12px rgb(22 28 45 / 0.18), 0 2px 6px rgb(22 28 45 / 0.06);
        text-align: center;
    }
    .error-brand {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.5rem;
        margin: 0 0 1.75rem;
        color: inherit;
        text-decoration: none;
    }
    .error-brand img { display: block; height: 3rem; width: auto; max-width: 12rem; object-fit: contain; }
    .error-brand svg { display: block; height: 3rem; width: 3rem; }
    .error-college {
        font-family: var(--font-display, ui-sans-serif), {!! $sans !!};
        font-size: 1rem;
        font-weight: 700;
        overflow-wrap: anywhere;
    }
    .error-code {
        margin: 0;
        font-family: var(--font-display, ui-sans-serif), {!! $sans !!};
        font-size: 4rem;
        font-weight: 800;
        line-height: 1;
        letter-spacing: -0.02em;
        color: rgb(var(--c-primary, {{ $rgb($c['primary']) }}));
    }
    .error-title {
        margin: 1rem 0 0;
        font-family: var(--font-display, ui-sans-serif), {!! $sans !!};
        font-size: 1.375rem;
        font-weight: 700;
        line-height: 1.3;
    }
    .error-text { margin: 0.75rem 0 0; color: rgb(100 116 139); font-size: 1rem; }
    .error-actions { margin: 2rem 0 0; }
    .error-button {
        display: inline-block;
        padding: 0.75rem 1.5rem;
        border-radius: 0.75rem;
        background: rgb(var(--c-primary, {{ $rgb($c['primary']) }}));
        color: rgb(var(--c-primary-fg, {{ $rgb($c['primary_fg']) }}));
        font-weight: 600;
        text-decoration: none;
    }
    .error-button:hover { opacity: 0.92; }
    .error-button:focus-visible { outline: 3px solid rgb(var(--c-primary, {{ $rgb($c['primary']) }}) / 0.4); outline-offset: 2px; }
    @media (min-width: 640px) {
        .error-card { padding: 3rem 2.5rem; }
        .error-code { font-size: 5rem; }
    }
</style>
