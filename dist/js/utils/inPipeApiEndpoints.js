/**
 * InPIPE API Endpoints Constants - Free Version
 * 
 * Centralized configuration of API endpoints for the free version.
 * All endpoints follow the pattern: inpipe-{entity}-{action}
 * 
 * @package InPipe
 * @subpackage Free
 * @since 1.0.0
 * @author Seresa
 * @license GPL-2.0+
 * @link https://seresa.io
 */

// API Endpoint Constants - Free Version Only
export const API_ENDPOINTS = {
    // debug log removed for production
    
    // Settings endpoints
    SETTINGS: 'inpipe-settings',

    // External UTM API admin endpoints (manage_options + nonce) - added in 1.1.2
    EXT_SETTINGS: 'inpipe-ext-settings',
    EXT_REGENERATE_KEY: 'inpipe-ext-regenerate-key',

    // UTM endpoints
    UTM_FETCH: 'inpipe-utm-fetch',
    UTM_SAVE: 'inpipe-utm-save',
    UTM_DELETE: 'inpipe-utm-delete',
    UTM_DECODE: 'inpipe-utm-decode',

    // UTM Options Management endpoints - added in 1.1.1
    UTM_OPTIONS_FETCH: 'inpipe-utm-options-fetch',
    UTM_OPTIONS_SAVE: 'inpipe-utm-options-save',
    UTM_OPTIONS_DELETE: 'inpipe-utm-options-delete',
    
    // Subscription endpoints
    SUBSCRIPTION_STATUS: 'inpipe-subscription-status',
    SUBSCRIPTION_VERIFY: 'inpipe-subscription-verify',
    SUBSCRIPTION_WEBHOOK: 'inpipe-subscription-webhook',

    // Premium Endpoints
    PREMIUM_STATUS: 'inpipe-premium-status',
    PREMIUM_INSTALL: 'inpipe-premium-install',
    PREMIUM_INSTALL_STATUS: 'inpipe-premium-install-status'
};

// Parameter name constants
export const PARAM_NAMES = {
    SUBSCRIPTION_CODE: 'subscription_code',
    UTM_DATA: 'utm_data',
    UTM_ID: 'utm_id',
    CHECK_TYPE: 'check_type'
};

export default API_ENDPOINTS;