@php($gid = 'lg'.substr(md5(uniqid('', true)), 0, 6))
<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" {{ $attributes }}>
    <defs>
        <linearGradient id="{{ $gid }}" x1="0" y1="0" x2="40" y2="40" gradientUnits="userSpaceOnUse">
            <stop offset="0" stop-color="rgb(var(--c-primary))"/>
            <stop offset="1" stop-color="rgb(var(--c-secondary))"/>
        </linearGradient>
    </defs>
    <rect width="40" height="40" rx="12" fill="url(#{{ $gid }})"/>
    <path d="M20 10.5 7.5 16.75 20 23l12.5-6.25L20 10.5Z" fill="#fff"/>
    <path d="M12.5 19.75v5.5c0 1.9 3.36 4.25 7.5 4.25s7.5-2.35 7.5-4.25v-5.5L20 23.5l-7.5-3.75Z" fill="#fff" fill-opacity=".75"/>
    <path d="M31.25 17.5v6.75" stroke="#5EEAD4" stroke-width="2" stroke-linecap="round"/>
    <circle cx="31.25" cy="25.5" r="1.75" fill="#5EEAD4"/>
</svg>
