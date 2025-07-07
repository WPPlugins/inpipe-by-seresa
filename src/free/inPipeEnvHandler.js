/**
 * Environment Handler for InPIPE plugin - FREE VERSION
 * Provides a unified interface for WordPress interactions in Vue components
 */

// Debug configuration - more flexible than a simple boolean flag
// debug log removed for production

class EnvHandler {
    constructor() {
        // Initialize properties with WordPress data
        this.wpData = window.inPipeData || {};
        this.apiUrl = this.wpData.apiUrl || '';
        this.debug = this.wpData.debug || false;
        
        // Setup logger
        this.setupLogger();
        
        // Free version always has premium status false
        this._initializePremiumStatus();
        
        // Log initialization
        this.log('Environment handler initialized (FREE VERSION)', 'debug', {
            hasNonce: !!this.wpData.nonce,
            apiUrl: this.apiUrl,
            isPremium: false
        });
    }
    
    /**
     * Initialize premium status - FREE VERSION always false
     * @private
     */
    _initializePremiumStatus() {
        // Free version - always false
        this._premiumStatus = false;
        this.log('Free version initialized - premium status: false', 'debug');
    }

    /**
     * Setup logging system with levels
     */
    setupLogger() {
        this.logLevels = {
            debug: 0,
            info: 1,
            warn: 2,
            error: 3
        };
        
        this.currentLogLevel = this.debug ? 'debug' : 'warn';
    }
    
    /**
     * Check if debug is enabled
     * @param {string} level - Minimum level to log ('error', 'warn', 'info', 'debug')
     * @return {boolean} True if debugging is enabled for this level
     */
    isDebugEnabled(level = 'info') {
        // Always enabled for production errors
        if (level === 'error') return true;
        
        // debug log removed for production
        
        // In production, only error level logs
        return level === 'error';
    }
    
    /**
     * Log messages with proper level filtering
     * @param {string} message - Message to log
     * @param {string} level - Log level (debug, info, warn, error)
     * @param {object} data - Additional data to log
     */
    log(message, level = 'info', data = null) {
        // Skip logging if debug is disabled for this level
        if (!this.isDebugEnabled(level)) return;
        
        const prefix = `[InPIPE-FREE]`;
        
        // Choose appropriate console method based on level
        switch (level) {
            case 'error':
                // debug log removed for production
                // Optionally collect errors for later reporting
                this._collectError(message, data);
                break;
                
            case 'warn':
                // debug log removed for production
                break;
                
            case 'debug':
                // debug log removed for production
                break;
                
            default:
                // debug log removed for production
                break;
        }
    }
    
    /**
     * Check if premium is active - FREE VERSION always returns false
     * @return {boolean} Always false for free version
     */
    isPremium() {
        return false;
    }
    
    /**
     * Get premium upgrade URL
     * @return {string} URL for upgrading to premium
     */
    getPremiumUrl() {
        return this.wpData?.premiumUrl || 'https://seresa.io/wordpress-plugin';
    }
    
    // Helper to normalize feature IDs
    normalizeFeatureId(id) {
        if (!id) return '';
        // Always convert underscores to hyphens for API routes and features
        return id.replace(/_/g, '-');
    }
    
    normalizeFeatureIdUnderscore(id) {
        if (!id) return '';
        // Convert hyphens to underscores for PHP variables and database fields
        return id.replace(/-/g, '_');
    }
    
    // Helper to normalize API routes
    normalizeApiRoute(route) {
        if (!route) return '';
        // Ensure API routes use hyphens
        let normalizedRoute = route.replace(/_/g, '-');
        
        // Special cases for common endpoints
        const routeMap = {
            '/get_settings': '/get-settings',
            '/update_settings': '/update-settings',
        };
        
        return routeMap[route] || normalizedRoute;
    }

    /**
     * Check if a feature is available - FREE VERSION simplified
     * @param {string} featureName - Name of the feature to check
     * @return {boolean} True if feature is available in free version
     */
    hasFeature(featureName) {
        const hyphenId = this.normalizeFeatureId(featureName);
        
        // Free version only supports these features
        const freeFeatures = ['settings', 'utm-coder', 'subscription'];
        
        // Check if feature is in free list
        return freeFeatures.includes(featureName) || 
               freeFeatures.includes(hyphenId);
    }
    
    /**
     * Get nonce for a specific action
     * @return {string|null} The nonce value or null if not found
     */
    getNonce() {
        return window.inPipeData?.nonce || null;
    }

    /**
     * Track premium feature interactions in free version
     * @param {string} feature - The premium feature name
     * @param {string} action - The interaction type (view, click, etc.)
     */
    trackPremiumInteraction(feature, action) {
        const interactionData = { 
            feature, 
            action, 
            timestamp: new Date().toISOString() 
        };

        this.log('Premium interaction tracked', 'debug', interactionData);
        
        // Dispatch event for potential analytics tracking
        const event = new CustomEvent('inpipe-premium-interaction', {
            detail: interactionData
        });
        
        window.dispatchEvent(event);
        
        // debug log removed for production
    }
    
    /**
     * Collect errors for potential remote logging
     * @param {string} message - Error message
     * @param {object} data - Error details
     * @private
     */
    _collectError(message, data) {
        try {
            // Store last 10 errors in memory
            this._errors = this._errors || [];
            this._errors.push({
                message,
                data,
                timestamp: new Date().toISOString()
            });
            
            // Keep only last 10 errors
            if (this._errors.length > 10) {
                this._errors.shift();
            }
        } catch (e) {
            // Fail silently - can't log the logging error
        }
    }

    /**
     * Get the WordPress locale (for date/time formatting or i18n)
     * @return {string} e.g. 'en_US' or fallback 'en_US'
     */
    getCurrentLocale() {
        return this.wpData?.locale || 'en_US';
    }
    
    /**
     * Get collected errors for debugging
     * @return {Array} Collection of errors
     */
    getErrorLog() {
        return this._errors || [];
    }

    isDebugMode() {
        return !!this.debug;
    }
}

// Export a singleton instance
export default new EnvHandler();