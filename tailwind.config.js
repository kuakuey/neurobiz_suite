import defaultTheme from 'tailwindcss/defaultTheme';
import colors from 'tailwindcss/colors';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/**/*.blade.php',
        './resources/**/*.js',
        './app/Livewire/**/*.php',
        './app/Support/**/*.php',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['DM Sans', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // Marca: morado. "teal" y "navy" se conservan como nombres para no
                // tocar cada vista; ahora apuntan a la paleta morada del tema glass.
                teal: colors.violet,
                navy: {
                    DEFAULT: '#2e1065',
                    700: '#1e0a47',
                },
                // Neutros con un matiz lavanda para armonizar con el morado.
                slate: {
                    50: '#faf8ff',
                    100: '#f3effc',
                    200: '#e7e0f6',
                    300: '#d3c9ea',
                    400: '#a79bc4',
                    500: '#7b6f98',
                    600: '#5d5278',
                    700: '#463d5e',
                    800: '#2f2842',
                    900: '#1e1830',
                    950: '#130e20',
                },
            },
            boxShadow: {
                sm: '0 4px 24px -4px rgb(91 33 182 / 0.12)',
                xl: '0 24px 60px -12px rgb(76 29 149 / 0.35)',
                glass: '0 8px 32px 0 rgb(91 33 182 / 0.14)',
            },
        },
    },
    plugins: [
        require('@tailwindcss/forms'),
    ],
};
