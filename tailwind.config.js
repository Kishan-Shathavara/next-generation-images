/** @type {import('tailwindcss').Config} */
module.exports = {
  content: ['./assets/src/**/*.{js,jsx}'],
  important: '#ngi-react-root',
  corePlugins: {
    preflight: false,
  },
  theme: {
    extend: {
      keyframes: {
        shimmer: {
          '0%': { backgroundPosition: '200% 0' },
          '100%': { backgroundPosition: '-200% 0' },
        },
      },
      animation: {
        shimmer: 'shimmer 1.5s linear infinite',
      },
    },
  },
  plugins: [],
};
