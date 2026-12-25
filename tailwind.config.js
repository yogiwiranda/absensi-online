/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    "./app/View/**/*.php",
    "./public/js/**/*.js"
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ["system-ui", "-apple-system", "Segoe UI", "Roboto", "sans-serif"]
      }
    }
  },
  plugins: []
};
