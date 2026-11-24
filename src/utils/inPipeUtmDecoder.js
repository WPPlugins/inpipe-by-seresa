/**
 * InPipe UTM Decoder
 * 
 * Handles UTM parameter decoding and URL manipulation for the InPipe Analytics plugin.
 * 
 * @package InPipe
 * @since 1.0.0
 */

// Ensures dataLayer exists
window.dataLayer = window.dataLayer || [];

/**
 * Initialize the UTM decoder functionality
 * 
 * @param {Object} config - Configuration object
 * @param {boolean} config.debug - Debug mode flag
 * @param {string} config.nonce - Security nonce (optional, for REST API)
 */
function initUtmDecoder(config) {
    const inpipeDecoderData = config || {};
    
    // Store original URL for reference
    window.inPipeOriginalRawUrl = window.inPipeOriginalRawUrl || window.location.href;
    
    // debug log removed for production
    
    // Parse URL parameters from the original URL to ensure we get the utm code
    const originalUrl = window.inPipeOriginalRawUrl;
    const urlParts = originalUrl.split('?');
    const queryString = urlParts.length > 1 ? urlParts[1] : '';
    const originalParams = new URLSearchParams(queryString);
    
    // debug log removed for production
    
    // Single ordered scan: first param that is a recognized coded token wins.
    // Recognition: legacy u#### shape OR membership in the custom-key registry.
    // Type-guard, not just a falsy-guard: the public init() entry point can be called
    // by premium/3rd-party code with an arbitrary config, so coerce anything that is
    // not a real array to [] (a string would make .includes() a substring test and
    // cause false-positive token matches).
    const customKeys = Array.isArray(inpipeDecoderData.customKeys) ? inpipeDecoderData.customKeys : [];
    const isCodedToken = (key) => (key.startsWith('u') && key.length === 5) || customKeys.includes(key);
    const uKey = [...originalParams.keys()].find(isCodedToken);
    const isCustomKey = uKey ? customKeys.includes(uKey) : false;

    // debug log removed for production

    if (uKey) {
        // Get the original UTM values from the original URL
        const originalUtmUrl = window.inPipeOriginalRawUrl;
        const utmCodedValue = originalParams.get(uKey);
        const utmCodedStringValue = `${uKey}=${utmCodedValue}`;

        // Write original coded URL data to sessionStorage synchronously, before the async
        // fetch below. This guarantees it exists on the destination page even if gorilla's
        // init (which awaits an IP fetch) hasn't run yet when the decoder navigates.
        try {
            sessionStorage.setItem('inpipe_original_coded', JSON.stringify({
                original_coded_url:              originalUtmUrl,
                original_utm_code:               uKey,
                original_utm_coded_string_value: utmCodedStringValue,
                original_utm_coded_value:        utmCodedValue,
                page_load_referrer:              document.referrer,
            }));
        } catch (e) {}

        // debug log removed for production

        // Prepare REST API request data — custom keys send both key and value.
        const requestData = {
            utm_key: uKey
        };
        if (isCustomKey) {
            requestData.utm_value = utmCodedValue;
        }
        
        // Track request start time for performance monitoring
        // debug log removed for production
        
        const fetchOptions = {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': inpipeDecoderData.nonce || ''
            },
            body: JSON.stringify(requestData)
        };

        // Retry once on transient server errors (502/503/504).
        // These are PHP-FPM overload or brief restart conditions that usually
        // clear within a few hundred milliseconds.
        const fetchWithRetry = (url, options, attempt) =>
            fetch(url, options).then(response => {
                if (!response.ok && [502, 503, 504].includes(response.status) && attempt < 2) {
                    // debug log removed for production
                    return new Promise(resolve =>
                        setTimeout(() => resolve(fetchWithRetry(url, options, attempt + 1)), 300)
                    );
                }
                return response;
            });

        fetchWithRetry('/wp-json/inpipe/v1/inpipe-decode-utm-code', fetchOptions, 1)
        .then(response => {
            // debug log removed for production

            if (!response.ok) {
                // debug log removed for production
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            // debug log removed for production
            
            if (data.success && data.data) {
                const utmParams = data.data;

                // debug log removed for production

                // Extract landing path (if provided by API)
                const landingPath = utmParams.landing_path || window.location.pathname;

                // debug log removed for production

                // Get current URL parameters to update
                const currentUrl = window.location.href;
                const currentUrlParts = currentUrl.split('?');
                const currentQueryString = currentUrlParts.length > 1 ? currentUrlParts[1] : '';
                const currentParams = new URLSearchParams(currentQueryString);

                // debug log removed for production

                // Update URL parameters (skip landing_path - it's not a UTM param)
                for (const [key, value] of Object.entries(utmParams)) {
                    if (key !== 'landing_path') {
                        currentParams.set(key, value);
                        // debug log removed for production
                    }
                }

                // Remove the original coded parameter
                currentParams.delete(uKey);
                // debug log removed for production

                // Build new URL with landing path and decoded UTM parameters
                const newUrl = `${landingPath}?${currentParams.toString()}`;

                // debug log removed for production

                // If landing path differs from current path, navigate to the new page
                if (window.location.pathname !== landingPath) {
                    // debug log removed for production

                    // Store decoded data for the destination page to emit utm_decoded and
                    // inPIPE_utm_decoded. Firing them here before navigation is unreliable —
                    // beforeunload fetches are cancelled by the browser on hard navigations.
                    // The destination page reads this sessionStorage entry and emits both
                    // events in its own batch alongside the page_view.
                    try {
                        sessionStorage.setItem('inpipe_pending_decode_events', JSON.stringify({
                            inpipe_utm_params:               utmParams,
                            original_utm_code:               uKey,
                            original_utm_url:                originalUtmUrl,
                            original_utm_coded_string_value: utmCodedStringValue,
                            original_utm_coded_value:        utmCodedValue,
                            resolved_url:                    window.location.origin + newUrl,
                        }));
                    } catch (e) {}

                    window.location.href = newUrl;
                    return; // Stop execution - page will reload
                }

                // Otherwise just update the query string without reloading
                history.replaceState({}, '', newUrl);
                // debug log removed for production
                
                // Push to dataLayer if it exists
                if (window.dataLayer) {
                    // Create an event object with UTM parameters
                    const utmEvent = {
                        event: 'inPIPE_utm_decoded',
                        inpipe_utm_params: utmParams,
                        original_utm_code: uKey,
                        original_utm_url: originalUtmUrl,
                        original_utm_coded_string_value: utmCodedStringValue,
                        original_utm_coded_value: utmCodedValue
                    };
                    
                    // debug log removed for production
                    
                    window.dataLayer.push(utmEvent);
                    
                    // debug log removed for production
                }
                
                // debug log removed for production
                
                // If InPipeTracker exists, track the UTM event directly
                if (window.inPipeTracker) {
                    // debug log removed for production
                    
                    const trackerEvent = {
                        utm_parameters: utmParams,
                        original_utm_code: uKey,
                        original_utm_url: originalUtmUrl,
                        original_utm_coded_string_value: utmCodedStringValue,
                        original_utm_coded_value: utmCodedValue,
                        event_sources: ['inpipe', 'utm_decoder']
                    };
                    
                    // debug log removed for production
                    
                    window.inPipeTracker.trackEvent('utm_decoded', trackerEvent);
                    
                    // debug log removed for production
                }
                
                // debug log removed for production
            }
            
            // debug log removed for production
        })
        .catch(error => {
            // debug log removed for production
            
            // Ensure function completes gracefully in production
            return false;
        });
    }
    
    // debug log removed for production
}

// Export the initialization function
window.inpipeUtmDecoder = {
    init: initUtmDecoder
};

// Auto-initialize if inPipeUtmData is available
if (typeof inPipeUtmData !== 'undefined') {
    try {
        // debug log removed for production
        initUtmDecoder(inPipeUtmData);
    } catch (e) {
        // debug log removed for production
        
        // Silent fail in production - UTM decoder is optional
        void 0;
    }
}
