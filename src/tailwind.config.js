/** @type {import('tailwindcss').Config} */
module.exports = {
  
  content: [
    "./src/**/*.{js,jsx,ts,tsx,vue}",  
    "./src/admin/components/**/*.vue",  
    "./includes/**/*.php"
  ],
  // Add safelist for dynamic classes
  safelist: [
      'bg-primary-50',
      'text-primary-500',
      'text-green-500',
      'text-yellow-500',
      // Add margin and padding patterns
      {
        pattern: /^(m|p)(t|b|l|r|x|y)?-[0-9]+$/,  // Match margin and padding utilities
      },
      {
        pattern: /^(bg|text|border)-(primary|slate|green|yellow|azure|navy|royal-blue|bright-blue|navy-blue|sky-blue|cool-gray|soft-blue|soft-purple|steel-blue|dark-purple)-/,
        variants: ['hover', 'focus', 'active']
      }
  ],
  theme: {
    extend: {
      colors: {
        // Primary Colors
        primary: {
          DEFAULT: '#de3163',
          hover: '#fa0c64',
          active: '#fd136a',
          light: '#ff2072',
          dark: '#e7055a',
          50: '#fff1f4', // Added for bg-primary-50
          500: '#de3163' // Added for text-primary-500
        },
        // Dark Accents
        slate: {
          DEFAULT: '#0e2228',
        },
        'dark-purple': '#261e43',
        navy: {
          DEFAULT: '#1b1f3c',
        },
        // Blue & Purple Accents
        'royal-blue': '#133796',
        'bright-blue': '#1442a7',
        azure: {
          DEFAULT: '#1255c1',
        },
        'navy-blue': '#152c78',
        // Light Accents
        'sky-blue': '#8dd3fa',
        'cool-gray': '#cfe1f5',
        'soft-blue': '#c5e2f7',
        'soft-purple': '#a579d4',
        'steel-blue': '#c9d0e0',
      },
      fontFamily: {
        // Add custom font families if needed
        // 'sans': ['Your Custom Font', ...defaultTheme.fontFamily.sans],
      },
      boxShadow: {
        // Custom shadow examples
        'custom-light': '0 2px 4px rgba(0, 0, 0, 0.1)',
        'custom-dark': '0 4px 6px rgba(0, 0, 0, 0.15)',
      },
      borderRadius: {
        // Custom border radius if needed
        'custom': '0.625rem',
      },
      transitionProperty: {
        // Custom transition properties
        'colors-all': 'color, background-color, border-color, text-decoration-color, fill, stroke',
      }
    },
  },
  plugins: [
    // Add any Tailwind plugins you might want to use
    // require('@tailwindcss/forms'),
    // require('@tailwindcss/typography'),
  ],
};