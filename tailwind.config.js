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
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                primary: { DEFAULT: token('primary'), fg: token('primary-fg') },
                accent: token('accent'),
                sidebar: { DEFAULT: token('sidebar'), fg: token('sidebar-fg') },
                page: token('page'),
                success: token('success'),
                warning: token('warning'),
                danger: token('danger'),
            },
            boxShadow: {
                card: '0 1px 2px 0 rgb(15 23 42 / 0.04), 0 1px 3px 0 rgb(15 23 42 / 0.06)',
            },
        },
    },

    plugins: [forms],
};
