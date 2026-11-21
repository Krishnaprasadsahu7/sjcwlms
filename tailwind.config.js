import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

// Brand colours come from CSS custom properties (see resources/css/app.css)
// so the super admin's Appearance screen can recolour the whole portal later.
const token = (name) => `rgb(var(--c-${name}) / <alpha-value>)`;

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['"Plus Jakarta Sans"', ...defaultTheme.fontFamily.sans],
                display: ['Fraunces', ...defaultTheme.fontFamily.serif],
            },
            colors: {
                primary: { DEFAULT: token('primary'), fg: token('primary-fg') },
                secondary: token('secondary'),
                accent: token('accent'),
                sidebar: { DEFAULT: token('sidebar'), 2: token('sidebar-2'), fg: token('sidebar-fg') },
                page: token('page'),
                success: token('success'),
                warning: token('warning'),
                danger: token('danger'),
            },
            boxShadow: {
                card: '0 1px 2px 0 rgb(30 27 75 / 0.04), 0 8px 24px -12px rgb(30 27 75 / 0.12)',
                glow: '0 10px 30px -10px rgb(var(--c-primary) / 0.55)',
            },
        },
    },

    plugins: [forms],
};
