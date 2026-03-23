/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    "./htdocs/**/*.{html,php,js}",
    "./htdocs/admin/**/*.{html,php,js}"
  ],
  darkMode: 'class',
  theme: {
    extend: {
      colors: {
        primary: '#ed804d',
        'primary-light': '#fef3ee'
      }
    },
  },
  plugins: [],
}
