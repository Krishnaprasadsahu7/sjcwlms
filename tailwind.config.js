import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

// Brand colours come from CSS custom properties (see resources/css/app.css)
// so the super admin's Appearance screen can recolour the whole portal later.
const token = (name) => `rgb(var(--c-${name}) / <alpha-value>)`;

/** @type {import('tailwindcss').Config} */
export default {
    // No dark theme: 'class' keeps the dark: classes in framework views (pagination) from following the OS.
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                // --font-sans / --font-display default to DM Sans / Outfit (app.css :root) and /theme.css overrides them.
                sans: ['var(--font-sans)', '"DM Sans"', ...defaultTheme.fontFamily.sans],
                display: ['var(--font-display)', 'Outfit', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                primary: { DEFAULT: token('primary'), fg: token('primary-fg') },
                secondary: token('secondary'),
                accent: token('accent'),
                'header-bg': token('header-bg'),
                'header-fg': token('header-fg'),
                link: token('link'),
                ink: token('ink'),
                page: token('page'),
                success: token('success'),
                warning: token('warning'),
                danger: token('danger'),
            },
            boxShadow: {
                card: '0 2px 14px 0 rgb(15 23 42 / 0.06)',
                lift: '0 18px 40px -16px rgb(15 23 42 / 0.25)',
            },
            keyframes: {
                float: { '0%, 100%': { transform: 'translateY(0)' }, '50%': { transform: 'translateY(-8px)' } },
            },
            animation: {
                float: 'float 5s ease-in-out infinite',
                'float-slow': 'float 7s ease-in-out infinite',
            },
        },
    },

    plugins: [forms],
};
