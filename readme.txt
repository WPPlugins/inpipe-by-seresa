=== inPIPE by Seresa ===
Contributors: seresa8 
Plugin URI: https://seresa.io/wordpress-plugin
Tags: UTM tracking, campaign tracking, UTM, server-side tracking, dataLayer
Requires at least: 6.5
Requires PHP: 8.3
Tested up to: 7.2
Stable tag: 2.1.7
License: GPL-2.0+
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The AI-ready UTM plugin. Build, mask, and decode tracking links — from the dashboard or through a secure REST API that your scripts, automations, and AI agents can call directly.

== Description ==

**Your UTM links shouldn't break because an ad blocker got in the way.** inPIPE masks UTM parameters behind short coded links, decodes them the moment a visitor lands, and pushes the full UTM data straight into the dataLayer — so GA4, GTM, Facebook Ads, and every other platform get clean, complete attribution data.

**Why coded links matter.** Standard UTM query strings are long, ugly, and a target — ad blockers strip them, social platforms can mangle them, and they look terrible when you paste them into a YouTube description, an Instagram bio, or a LinkedIn post. inPIPE replaces all of that with a short, clean parameter like `?u4gf2=ABC123` or `?video=HY67T3`. The links are compact enough to drop into any platform without breaking, and because the parameters don't look like UTMs, ad blockers let them through. Your visitors see a tidy URL. Your analytics see the full attribution. Nothing gets lost. And because inPIPE includes a full REST API, you can build link generation straight into any workflow — n8n, Zapier, Make, custom scripts, or your own AI agents can create and manage coded UTM links without ever opening the dashboard.

**Two ways to create coded UTM links — pick the one that fits your workflow:**

1. **From the admin UI** — generate coded links with auto-generated short codes (e.g. `?u4gf2=ABC123`). Point, click, copy, done.
2. **From the REST API** — do the same programmatically, *plus* create **custom readable keys**: supply your own key like `video`, `article`, or `promo`, and inPIPE mints a unique code value for clean, branded links like `yoursite.com/?video=HY67T3`. Perfect for AI agents, n8n flows, Zapier, or any script that needs to generate tracking links at scale.

**Built for the agentic era.** The UTM API ships with scoped API keys (read-only and read-write, encrypted at rest), rate limiting, IP throttling, and a storage cap — production-grade security so you can hand a key to an automation and sleep at night.

- Generate & manage plain or coded UTM links from the dashboard
- Decode coded links on-site and push full UTM data to the dataLayer
- Bypass ad blockers — your tracking data arrives intact
- **REST API** with 4 endpoints: generate, list, delete, status
- **Custom readable keys** (API) — `?video=HY67T3` instead of `?u4gf2=ABC123`
- Works with GA4, GTM, Facebook Ads, server-side tagging & more
- [Full API documentation](https://support.seresa.io/docs/inpipe-utm-api-documentation)

== Features ==
- Generate and store UTM query string URLs — both plain and coded
- Two coded-link modes: auto short codes (UI + API) and custom readable keys (API)
- Decode coded UTM query strings on site visits and push original UTM data to the dataLayer
- Bypass ad blockers to ensure accurate data collection
- Secure REST API for external tools, scripts, and AI automations

=== UTM API Access — External REST API (new) ===
Connect external tools, scripts, and AI automations directly to your UTM links through a secure, key-protected REST API. Enable it from the **UTM API Access** panel (shown when UTM Processing is on), provision your scoped keys, and call four server-to-server endpoints under `/wp-json/inpipe/v1/ext/`:

- `POST /inpipe/v1/ext/utm-generate` — create a new UTM-tagged link, or update an existing one by its short code
- `GET /inpipe/v1/ext/utm-list` — retrieve your saved UTM records, with filtering and pagination
- `DELETE /inpipe/v1/ext/utm-delete` — permanently delete a record by its short code
- `GET /inpipe/v1/ext/status` — check the API toggle states and your current rate-limit budgets

Secured with HTTPS-only transport, two scoped API keys (read-only and read-write, encrypted at rest), per-operation rate limiting, per-site IP throttling, a same-site domain guard, and an admin-configurable storage cap.

Example — create a UTM-tagged link (`POST /inpipe/v1/ext/utm-generate`):

`
curl -X POST https://your-site.com/wp-json/inpipe/v1/ext/utm-generate \
  -H "X-InPipe-Key: YOUR_READ_WRITE_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "base_url": "https://your-site.com/landing",
    "utm_source": "newsletter",
    "utm_medium": "email",
    "utm_campaign": "summer_sale",
    "custom_params": [ { "key": "partner", "value": "acme" } ]
  }'
`

Example response:

`
{
  "success": true,
  "error": null,
  "data": {
    "code": "u4gf2",
    "coded_url": "https://your-site.com/landing?u4gf2=84729301",
    "full_url": "https://your-site.com/landing?utm_source=newsletter&utm_medium=email&utm_campaign=summer_sale",
    "utm_source": "newsletter",
    "utm_medium": "email",
    "utm_campaign": "summer_sale",
    "custom_params": [ { "key": "partner", "value": "acme" } ],
    "created_at": "2026-06-19T10:24:00Z",
    "updated_at": "2026-06-19T10:24:00Z"
  }
}
`

**Custom readable keys (new):** By default the API auto-generates each link's short code (like `u4gf2`). You can instead supply your own readable key — such as `video`, `article`, or `document` — and inPIPE generates a unique, clean code value for it, producing shareable links like `https://your-site.com/?video=HY67T3`. Pass `custom: true` with a `custom_key` on the generate endpoint; omit it for the default behaviour. Keys are short lowercase labels (letters and digits, 2–10 characters); the generated value is a fixed 6-character code, kept short so links survive being copied and shared intact. Custom keys are category labels, not a per-link field — you can define up to **50 distinct custom keys** per site, and each key can back an unlimited number of links. The 50-key limit keeps the feature lightweight (the key list is held in memory on every page load) and is ample for the handful of categories a typical site uses.

Example — create a link with a custom readable key (`POST /inpipe/v1/ext/utm-generate`):

`
curl -X POST https://your-site.com/wp-json/inpipe/v1/ext/utm-generate \
  -H "X-InPipe-Key: YOUR_READ_WRITE_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "base_url": "https://your-site.com/landing",
    "utm_source": "newsletter",
    "utm_medium": "email",
    "utm_campaign": "summer_sale",
    "custom": true,
    "custom_key": "video"
  }'
`

Example response (inPIPE generates the `coded_value`; the response adds `custom_key` and `coded_value`):

`
{
  "success": true,
  "error": null,
  "data": {
    "code": "u4gf2",
    "coded_url": "https://your-site.com/landing?video=HY67T3",
    "full_url": "https://your-site.com/landing?utm_source=newsletter&utm_medium=email&utm_campaign=summer_sale",
    "utm_source": "newsletter",
    "utm_medium": "email",
    "utm_campaign": "summer_sale",
    "custom_params": [],
    "created_at": "2026-06-19T10:24:00Z",
    "updated_at": "2026-06-19T10:24:00Z",
    "custom_key": "video",
    "coded_value": "HY67T3"
  }
}
`

The record keeps its short `code` (`u4gf2`) as its internal id, so you still update or delete a custom-key link by its `code` exactly like any other record.

**Full documentation, authentication details, and more code examples:** [inPIPE UTM API Documentation](https://support.seresa.io/docs/inpipe-utm-api-documentation)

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

= What is UTM API Access? =
UTM API Access is a secure, key-protected REST API that lets external tools, scripts, and AI automations create, list, update, and delete your UTM links without using the dashboard. It exposes four server-to-server endpoints under `/wp-json/inpipe/v1/ext/` — `utm-generate`, `utm-list`, `utm-delete`, and `status`. Full details, authentication, and code examples are in the [inPIPE UTM API Documentation](https://support.seresa.io/docs/inpipe-utm-api-documentation).

= How do I enable the UTM API and get my API keys? =
First make sure **UTM Processing** is enabled, then open the **UTM API Access** panel in the inPIPE settings. Turn on the master toggle to provision your two scoped keys — a **read-only** key (for `utm-list` and `status`) and a **read-write** key (also required for `utm-generate` and `utm-delete`). You can copy or regenerate the keys at any time from the panel.

= Is the UTM API secure? =
Yes. Every request is served over HTTPS only and must carry a valid API key. The two keys are scoped (read-only vs. read-write) and stored **encrypted at rest** using libsodium, with the encryption key derived from your wp-config salts and never written to the database. The layer also applies per-operation rate limiting, per-site IP throttling, a same-site domain guard, and a storage cap. The endpoints are server-to-server only (browser CORS is suppressed).

= Where can I find full UTM API documentation? =
Complete documentation — endpoint reference, request/response formats, authentication, rate limits, and examples — is available here: [inPIPE UTM API Documentation](https://support.seresa.io/docs/inpipe-utm-api-documentation)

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

= 2.1.7 - 2026-12-05 =
* Changed: Admin UI design refresh — upgraded Vue.js look and feel

= 2.1.6 - 2026-12-01 =
* Fixed: Loader sequence bug affecting premium module initialization

= 2.1.5 - 2026-12-01 =
* Changed: Updated plugin tags for better discoverability on WordPress.org.

= 2.1.4 - 2026-12-01 =
* Changed: Improved plugin description — clearer explanation of coded UTM links, REST API capabilities, custom readable keys, and agentic workflows.

= 2.1.3 - 2026-12-01 =
**Compatibility: verified against WordPress 7.2**

= COMPATIBILITY =
* **Tested up to WordPress 7.2**: Full compatibility audit passed — plugin activation, the `inpipe/v1` REST surface, admin UI, and the UTM decoder were exercised against WordPress 7.2 (PHP 8.3) with no deprecations, warnings, or errors
* No deprecated WP 7.2 functions in use (`compression_test`, `script_concat_settings`, `wp_start_cross_origin_isolation_output_buffer` etc.)
* SQL layer verified safe against the WP 7.2 `NO_BACKSLASH_ESCAPES` default change — all queries use `$wpdb->prepare()`
* Admin menu icon uses `add_menu_page()` icon parameter (not CSS pseudo-elements), so the Dashicons-to-SVG migration has no effect
* REST endpoints use the plugin's own `inpipe/v1` namespace only — unaffected by the comments endpoint `status` array change

= 2.1.1 - 2026-12-01 =
* Fixed: Subscription data no longer clobbered on hourly sync — premium-enriched fields (renewal date, plan name, pipe entitlements) now survive free's normalization pass.
* Fixed: "Renews On" date in the admin now shows the correct Stripe period-end timestamp instead of "Unknown".
* Fixed: Cache-busting added to emergency fallback script loader — new builds now load correctly through the dynamic injection path.
* Added: inPIPE entitlement data (base/used/addon slots) localised for the Vue admin, mirroring outPIPE entitlements.
* Changed: Connections tab title and description updated to reflect both inPIPEs and outPIPEs.

= 2.1.0 - 2026-11-24 =
**New: custom readable UTM keys for the external REST API**

= NEW FEATURES =
* Custom readable UTM keys for the external REST API. You can now supply your own key — such as "video", "article" or "book" — via `custom: true` and `custom_key` on the generate endpoint, and inPIPE mints a short, unique code value for clean, shareable links like https://yoursite.com/?video=HY67T3. Keys are short lowercase labels; up to 50 distinct keys per site, each backing an unlimited number of links. (Available through the API only.)

= BUG FIXES =
* The admin UTM list now refreshes correctly after an update.
* Removed a duplicate key in the admin translation strings that could hide some settings labels.

= TECHNICAL =
* Internal coding-standards cleanup across the UTM API and admin code.

= 2.0.6 - 2026-11-06 =
**Enhancements: admin UI improvements and premium install diagnostics**

= ENHANCEMENTS =
* **Modal help button**: Modals now support an optional help link — a small help icon appears next to the title, linking to the relevant documentation page
* **Tooltip width fix**: Info tooltips in the External API panel no longer shrink-wrap to a single word per line; width is now consistent and configurable via CSS variable
* **Premium install flow now records a timestamped step log**: Each stage of the premium upgrade (download, extraction, integration, activation) writes a timestamped entry to `inpipe_premium_install_status` in `wp_options`, so the full timeline is available for diagnostics after install
  - Each entry includes both a human-readable UTC timestamp (`time_utc`) and epoch milliseconds (`time_ms`) for precise duration analysis
  - Retrieve with `wp option get inpipe_premium_install_status --format=json`
  - The record persists after install for support/troubleshooting — no debug mode required
* **Onboarding state now passed to the admin UI**: Premium's onboarding-completed flag is included in the Vue app settings, so the frontend can conditionally show onboarding flows

= 2.0.5 - 2026-09-02 =
**Compatibility: verified against WordPress 7.1**

= COMPATIBILITY =
* **Tested up to WordPress 7.1**: Plugin activation, the full `inpipe/v1` REST surface, and the admin UI were exercised on WordPress 7.1 (PHP 8.3) with no deprecations, warnings, or errors
* **Minimum WordPress raised to 6.5**: The supported floor moves up alongside the tested ceiling; PHP 8.3 remains the minimum

= 2.0.4 - 2026-08-09 =
**Bug fix: encrypted values could fail to decrypt on some Lightspeed hosts**

= BUG FIXES =
* **Stored secrets (e.g. API keys) now decrypt reliably on hosts without native libsodium**: On servers where libsodium runs through the pure-PHP polyfill (seen on some Lightspeed hosts), the secure key-wipe step threw an error that aborted the entire decrypt, so encrypted values could not be read back (for example, a saved API key was reported as "not configured")
  - The key-wipe (`sodium_memzero`) is memory hygiene, not part of the encrypt/decrypt result; a failure there is now caught and no longer breaks encryption or decryption

= TECHNICAL =
* Added `InPipe_Encryption::safe_memzero()` — wraps `sodium_memzero()` and falls back to overwriting the key variable when the polyfill cannot securely wipe memory, so `encrypt()`/`decrypt()` succeed regardless of the libsodium implementation

= 2.0.3 - 2026-07-24 =
**Bug fix: broken admin styles after upgrading to Premium (stale cached CSS)**

= BUG FIXES =
* **Admin UI no longer loads stale CSS after a Premium upgrade**: The settings screen now pulls the real stylesheet directly, so the new styles appear immediately instead of requiring a manual browser/CDN cache clear
  - The admin styles were enqueued through a build-generated redirect stub (`inPipeAdmin.css`) that only did `@import './inPipeMain.css';`. WordPress applied the cache-busting version to the stub, but the imported `inPipeMain.css` — which actually contains the styles — was requested with no version query, so browsers and CDNs kept serving the old cached bundle after the upgrade
  - The admin stylesheet now enqueues `inPipeMain.css` directly, so the `inpipe_assets_version` cache-buster applies to the file that holds the CSS

= TECHNICAL =
* `enqueue_admin_assets()` in `class-inpipe-vue-admin.php` now registers `dist/css/inPipeMain.css` instead of the `dist/css/inPipeAdmin.css` redirect stub, keyed to `inpipe_assets_version`
* No change to what styles are shipped — only which file WordPress requests, so the version query busts the actual bundle

= 2.0.2 - 2026-07-20 =
**Database schema support for the premium Harvest Lite trial**

= TECHNICAL =
* Added a `data_access_key` column to the `wp_inpipe_pluginsettings` table to store the read-only data key issued to premium Harvest Lite trial sites
* Bumped the internal database schema version so existing installs add the new column automatically on update (via dbDelta), rather than only on a fresh activation
* No changes to free-plugin behavior, UTM tracking, the admin UI, or any stored data

= Earlier versions =
Changelog entries for releases before 2.0.2 have been trimmed to keep this readme tidy. The full history remains available in the plugin's SVN tags: https://plugins.svn.wordpress.org/inpipe-by-seresa/tags/

== License ==  
This plugin is licensed under the GNU General Public License v2.0 or later.  
For more details, visit: https://www.gnu.org/licenses/gpl-2.0.html  

== Support ==  
For **free users**: Report issues on our GitHub page:  
🔗 [GitHub Issues](https://github.com/seresa8/inPIPE-by-Seresa-issues/issues)  

For **general inquiries**, contact us at [support@seresa.io](mailto:support@seresa.io).  

For **premium users**: Get priority support at 🔗 [seresa.io/support](https://seresa.io/support).   
