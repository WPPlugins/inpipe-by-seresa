module.exports = {
    plugins: {
        'postcss-import': {},  // ✅ Ensures CSS imports work correctly
        'tailwindcss': {},
        'autoprefixer': {},
        'postcss-preset-env': {
            stage: 3,
            features: {
                'nesting-rules': true
            }
        }
    }
};
