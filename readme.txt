=== inPIPE by Seresa ===
Contributors: seresa8 
Plugin URI: https://seresa.io/wordpress-plugin
Tags: UTM tracking, UTM encoding, dataLayer, server-side tracking, ad blocker bypass
Requires at least: 6.4
Requires PHP: 8.3
Tested up to: 6.8
Stable tag: 1.0.0
License: GPL-2.0+
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate, store, and decode UTM parameters for enhanced tracking in Google Analytics, Facebook Ads, and other platforms with dataLayer integration.

== Description ==
WP inPIPE by Seresa allows you to generate, store, and manage UTM parameters—both plain and coded. The plugin automatically decodes coded UTM query strings when visitors land on your website, pushing the full UTM data to the dataLayer. This helps bypass ad blockers and improves tracking in Google Analytics, Facebook Ads, and other platforms.  

- Generate & manage UTM query strings with ease  
- Supports both **plain and coded UTM parameters**  
- Decodes coded UTM links on-site and sends data to the dataLayer  
- Reduces tracking disruptions caused by ad blockers  
- Works with GA4, GTM, Facebook Ads & more  

**Use WP inPIPE for more reliable UTM tracking and better data collection!**

== Features ==
- Generate and store UTM query string URLs based on user input  
- Encode UTM parameters to enhance tracking accuracy  
- Decode UTM query strings on site visits and push the original UTM data to the dataLayer  
- Potentially bypass ad blockers to ensure accurate data collection  

== Installation ==
1. Upload the plugin folder to your WordPress plugin directory (`wp-content/plugins/`).  
2. Activate the plugin through the **Plugins > Installed Plugins** menu in WordPress.  

== Configuration ==
- Navigate to **Admin Dashboard > inPIPE** to manage plugin settings.
- Enable automatic UTM processing in the settings panel.
- Use the **UTM Coder** to create, edit, or delete UTM query strings.

== Frequently Asked Questions ==  

= Can I use this plugin just to generate UTM parameter query strings? =  
Yes! The plugin allows you to easily generate **UTM parameter query strings** for your marketing campaigns. You can create both **plain and coded UTM query strings** with simple click options. If you only need to generate and use UTM parameters without decoding, you can do so without enabling the decoding feature.

= Can I use plain UTM parameters instead of coded ones? =  
Yes! The plugin supports both **plain and coded UTM parameters**. If you don’t enable decoding, your standard UTM parameters will work as usual. If you want extra protection against ad blockers, you can enable decoding in the plugin settings.  

= How do I enable coded UTM decoding? =  
Go to **Settings > WP inPIPE** and turn on the option for **Coded UTM Processing**. When enabled, the plugin will detect and decode coded UTM query strings, replacing them with the full UTM parameters in the URL bar and pushing them to the dataLayer.  

= How does this help with Google Tag Manager (GTM)? =  
By pushing **decoded UTM parameters** directly into the **dataLayer**, Web GTM can receive the data without requiring extra configurations to extract and manage UTM values. This simplifies tracking setup and ensures cleaner data in your analytics.   

== External Services ==

This plugin connects to external services hosted by Seresa.io for the following purposes:

**Subscription Verification & Premium Package Downloads**
   - **Service:** The plugin uses the API at [https://sub.seresa.app] to verify premium subscriptions and to download premium packages or updates.
   - **When:**
     - Subscription verification occurs when you attempt to access premium features or validate your license.
     - Package downloads occur when you install or update premium components from within the plugin.
   - **Data Sent:**
     - The plugin sends your license key, site URL, and (if applicable) the requested package identifier to the API.
   - **Purpose:**
     - To verify your entitlement to premium features and to deliver premium package files securely.
   - **Terms of Service:** [https://seresa.io/terms]
   - **Privacy Policy:** [https://seresa.io/privacy]

**Other Hosted Services**
   - See below for additional premium features that may rely on external event processing (e.g., Transmute Engine).

1. Subscription Verification
   * What: The plugin connects to https://sub.seresa.app/premium-downloader/v1/verify-subscription to validate subscription codes
   * When: This occurs only when a user enters a subscription code in the admin panel to activate premium features
   * Data sent: Subscription code entered by the user, site URL, and WordPress version
   * Purpose: To verify the validity of subscription purchases and enable premium features
   * Provider: Seresa.io - [Terms of Service](https://seresa.io/terms) and [Privacy Policy](https://seresa.io/privacy)

2. Package Installation
   * What: The plugin connects to https://sub.seresa.app/premium-downloader/v1/download to download premium components
   * When: This occurs only after subscription verification when the user initiates the installation of premium features
   * Data sent: Verified subscription code, site URL, WordPress version, and PHP version
   * Purpose: To securely download and install authorized premium components
   * Provider: Seresa.io - [Terms of Service](https://seresa.io/terms) and [Privacy Policy](https://seresa.io/privacy)

3. Transmute Engine (Premium Feature)
   * What: Premium users' event data is processed through Transmute Engine, a server-side event processing service
   * When: When events are triggered on your website (page views, clicks, form submissions, etc.)
   * Data sent: Event data, UTM parameters, and tracking information
   * Purpose: To process and route event data to your configured third-party services
   * How it works: Transmute Engine acts as a first-party server to your website, temporarily processing data without permanent storage, and forwarding it to your specified endpoints
   * Provider: Seresa.io - [Terms of Service](https://seresa.io/terms) and [Privacy Policy](https://seresa.io/privacy)

No data is shared with third parties beyond Seresa.io, and all connections use secure HTTPS encryption. Users can choose not to use premium features, in which case no external connections will be made.

== Third-Party Libraries ==

This plugin uses the following third-party libraries:

1. Vue.js
   * What: A progressive JavaScript framework for building user interfaces
   * Website: https://vuejs.org/
   * License: MIT License - https://github.com/vuejs/vue/blob/main/LICENSE

2. Vue Toastification
   * What: Toast notification library for Vue.js
   * Website: https://github.com/Maronato/vue-toastification
   * License: MIT License

3. Lucide Icons
   * What: Beautiful & consistent icon toolkit for Vue.js
   * Website: https://lucide.dev/
   * License: ISC License - https://github.com/lucide-icons/lucide/blob/main/LICENSE

4. Axios
   * What: Promise-based HTTP client for JavaScript
   * Website: https://axios-http.com/
   * License: MIT License

5. Pinia
   * What: State management library for Vue.js
   * Website: https://pinia.vuejs.org/
   * License: MIT License

6. Vue I18n
   * What: Internationalization plugin for Vue.js
   * Website: https://vue-i18n.intlify.dev/
   * License: MIT License

7. Tailwind CSS
   * What: Utility-first CSS framework
   * Website: https://tailwindcss.com/
   * License: MIT License

8. WordPress JavaScript Libraries
   * What: Official WordPress JavaScript libraries (@wordpress/api-fetch, @wordpress/components, @wordpress/element, @wordpress/i18n)
   * Website: https://developer.wordpress.org/block-editor/reference-guides/packages/
   * License: GPL-2.0+ License

All third-party libraries used are compatible with the GPL-2.0+ license of this plugin.

== Build Tools and Source Code Access ==

This plugin uses modern frontend tools (Vue.js, Vite, Axios) to build its admin interface. The full, human-readable source code is included directly within the plugin package under the /src directory.

Included source code:
	•	/src/ contains all original Vue 3 components, Pinia store, and JavaScript modules
	•	/dist/ contains the compiled production build
	•	/src/README.md contains full build instructions and configuration references

Build Toolchain:
	•	Vue.js 3
	•	Vite
	•	Tailwind CSS
	•	PostCSS
	•	Vitest
	•	Grunt

To rebuild the admin interface from source:
	1.	Navigate to the /src directory
	2.	Run npm install
	3.	Run npm run build:free or npm run build:premium to compile assets to /dist

This ensures full compliance with WordPress.org’s guidelines requiring human-readable source code for all minified or bundled assets.

For detailed developer instructions, see /src/README.md.

== Changelog ==  
= 1.0.0 =  
- Initial release.  

== License ==  
This plugin is licensed under the GNU General Public License v2.0 or later.  
For more details, visit: https://www.gnu.org/licenses/gpl-2.0.html  

== Support ==  
For **free users**: Report issues on our GitHub page:  
🔗 [GitHub Issues](https://github.com/seresa8/inPIPE-by-Seresa-issues/issues)  

For **general inquiries**, contact us at [support@seresa.io](mailto:support@seresa.io).  

For **premium users**: Get priority support at 🔗 [seresa.io/support](https://seresa.io/support).   
