import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            fontFamily: {
                'gg-display': ['"Bricolage Grotesque"', ...defaultTheme.fontFamily.sans],
                'gg-body': ['"IBM Plex Sans"', ...defaultTheme.fontFamily.sans],
                'gg-mono': ['"JetBrains Mono"', ...defaultTheme.fontFamily.mono],
            },
            colors: {
                gg: {
                    bg: '#0D0F13',
                    surface: '#161922',
                    raised: '#1E222D',
                    border: '#2A2F3B',
                    // Contour des champs : 3:1 minimum sur bg, surface et raised.
                    field: '#6B7384',
                    ink: '#EDEFF3',
                    soft: '#B4BCC8',
                    faint: '#9AA3B2',
                    lime: '#B8F23A',
                    'lime-deep': '#A5DC2E',
                    promo: '#FF8A4C',
                    wait: '#F2C14E',
                    danger: '#FF7B7B',
                },
            },
        },
    },

    plugins: [forms],
};
