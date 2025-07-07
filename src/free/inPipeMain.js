/**
 * inPIPE Free Plugin Entry Point
 *
 * Bootstrap and initialize the free version of the inPIPE WordPress plugin admin interface.
 * This file creates a clean Vue application with no premium dependencies or complexity.
 *
 * @package InPipe
 * @subpackage Free
 * @since 1.0.0
 * @author Seresa
 * @license GPL-2.0+
 * @link https://seresa.io
 */

import { createApp } from 'vue';
import Toast from "vue-toastification";
import inPipeApp from './inPipeApp.vue';
import { $__ } from '@utils/inPipeTranslate.js';

// CSS imports
import '@config/inPipeStyle.css';
import '@config/inPipeTailwindDirectives.css';
import '@config/inPipeGlobalColors.css';
import 'vue-toastification/dist/index.css';

// Simple toast settings for free version
const inPipeToastOptions = {
  position: "top-right",
  timeout: 2000,
  closeOnClick: true,
  pauseOnHover: true,
  draggable: true,
  showCloseButtonOnHover: false,
  hideProgressBar: false,
  icon: true,
  containerClassName: "vue-toast-wp-admin"
};

// Create clean Vue app - no Pinia, no stores
const app = createApp(inPipeApp);

// Register translation utility globally
app.config.globalProperties.$__ = $__;

// Simple error handler
app.config.errorHandler = (err, vm, info) => {
  // debug log removed for production
};

// Global error handlers
window.addEventListener('error', function(event) {
  // debug log removed for production
});

window.addEventListener('unhandledrejection', function(event) {
  // debug log removed for production
});

/**
 * Bootstrap function for WordPress admin
 *
 * @since 1.0.0
 * @return {void}
 */
window.InPipeAdminApp = () => {
  // debug log removed for production

  // Basic environment checks
  if (typeof Vue === 'undefined') {
    // debug log removed for production
    return;
  }

  if (typeof inPipeData === 'undefined') {
    // debug log removed for production
    return;
  }
  
  // Wait for DOM
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountApp);
  } else {
    mountApp();
  }
};

/**
 * Mount the Vue application to the DOM
 *
 * @since 1.0.0
 * @return {void}
 */
function mountApp() {
  // debug log removed for production
  
  const mountEl = document.getElementById('inpipe-admin-app');
  
  if (!mountEl) {
    // debug log removed for production
    return;
  }

  // Check if already mounted
  if (mountEl.__vue_app__) {
    // debug log removed for production
    return;
  }

  try {
    // debug log removed for production
    
    // Add toast plugin
    app.use(Toast, inPipeToastOptions);
    
    // Mount the clean free app
    app.mount(mountEl);
    
    // debug log removed for production
    
    // Simple verification
    setTimeout(() => {
      const hasNavElements = mountEl.querySelectorAll('.nav-list, .inpipe-nav').length > 0;
      const hasContent = mountEl.querySelectorAll('.tab-content, .inpipe-content').length > 0;
      
      // debug log removed for production
    }, 100);
    
  } catch (error) {
    // debug log removed for production
    
    // Simple error fallback
    mountEl.innerHTML = `
      <div style="padding: 20px; background-color: #f5f5f5; border-radius: 5px; text-align: center;">
        <h1>inPIPE Free - Loading Error</h1>
        <p>Failed to initialize the application. Please try refreshing the page.</p>
        <button onclick="window.location.reload()" style="padding: 10px 20px; background-color: #de3163; color: white; border: none; border-radius: 3px; cursor: pointer; margin-top: 10px;">
          Reload Page
        </button>
      </div>
    `;
  }
}