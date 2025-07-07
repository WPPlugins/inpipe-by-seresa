/**
 * WordPress Translation Bridge for Vue JS admin components
 *
 * @package InPipe
 * @author Seresa
 * @license GPL-2.0+
 * @link https://seresa.io
 * @since 1.0.0
 *
 * This file creates a bridge between WordPress translations and Vue JS components
 */

// WordPress locale information with fallback to browser language
const wpLocale = window.inPipeLocale || {
  code: navigator.language.replace("-", "_") || "en_US", // Try browser language first
  text_direction: "ltr", // Default to LTR as fallback
};

/**
 * Translation function that gets strings from WordPress
 *
 * @param {string} key - The translation key (dot notation for nested objects)
 * @param {string} fallback - Fallback text if translation is not found
 * @returns {string} Translated text
 */
function __(key, fallback = "") {
  const getNestedValue = (obj, path) => {
    return path.split(".").reduce((prev, curr) => {
      return prev && typeof prev === "object" && curr in prev
        ? prev[curr]
        : null;
    }, obj);
  };

  const value = getNestedValue(window.inPipeTranslations || {}, key);

  if (value !== null && value !== undefined) {
    return value;
  }

  // debug log removed for production

  return fallback || key;
}

/**
 * Get current WordPress locale code
 * @returns {string} Locale code (e.g., 'en_US', 'fr_FR')
 */
function getLocale() {
  return wpLocale.code;
}

/**
 * Check if current WordPress locale is RTL
 * @returns {boolean} True if RTL
 */
function isRTL() {
  return wpLocale.text_direction === "rtl";
}

// debug log removed for production

// Export all functions
export { __, getLocale, isRTL };

// Also export __ as $__ for convenience
export { __ as $__ };
