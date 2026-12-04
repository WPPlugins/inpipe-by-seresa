<!--
/**
 * inPIPE Free Application Main Component
 *
 * Clean Vue application with restored original look and feel but simplified codebase.
 * Combines the sidebar navigation and styling from App.vue with the clean structure from inPipeApp.vue.
 *
 * @package InPipe
 * @subpackage Free
 * @since 1.0.0
 * @author Seresa
 * @license GPL-2.0+
 * @link https://seresa.io
 */
-->

<template>
  <div id="app" class="layout">
    <!-- Mobile Menu Toggle -->
    <button 
      class="mobile-menu-toggle" 
      :aria-expanded="isMobileMenuOpen"
      @click="isMobileMenuOpen = !isMobileMenuOpen"
    >
      <Menu v-if="!isMobileMenuOpen" class="toggle-icon" />
      <X v-else class="toggle-icon" />
      <span class="sr-only">{{ $__('common.toggle_menu', 'Toggle Menu') }}</span>
    </button>

    <!-- Sidebar -->
    <aside class="menu" :class="{ 'menu-open': isMobileMenuOpen }">
      <!-- Logo Section -->
      <div class="logo-section flex flex-col items-center text-center">
        <div class="logo-container">
          <img v-if="logoUrl" 
              :src="logoUrl" 
              alt="Seresa Logo" 
              class="logo-img w-auto h-auto" />
          <div v-else 
              class="logo-placeholder"
              aria-label="InPIPE Logo Placeholder">
            inPIPE
          </div>
        </div>
        <span class="logo-text font-semibold text-lg pt-0">inPIPE<sup class="trademark">™</sup> by Seresa</span>
        <div class="free-badge">{{ $__('app.subscription_status.free', 'Free') }}</div>
      </div>

      <!-- Navigation -->
      <ul class="nav-list">
        <li data-tab="settings" :class="{ 'is-active': activeTab === 'settings' }">
          <a class="tab-item" @click="changeTab('settings')">
            <Settings class="tab-icon" />
            <span>{{ $__('tabs.settings', 'Settings') }}</span>
          </a>
        </li>
        <li data-tab="utm-coder" :class="{ 'is-active': activeTab === 'utm-coder' }">
          <a class="tab-item" @click="changeTab('utm-coder')">
            <Link class="tab-icon" />
            <span>{{ $__('tabs.utm_coder', 'UTM Coder') }}</span>
          </a>
        </li>
        <li data-tab="subscription" :class="{ 'is-active': activeTab === 'subscription' }">
          <a class="tab-item" @click="changeTab('subscription')">
            <Box class="tab-icon" />
            <span>{{ $__('tabs.subscription', 'Subscription') }}</span>
          </a>
        </li>
      </ul>
      
      <!-- Upgrade to Premium -->
      <div class="upgrade-container">
        <div class="upgrade-box">
          <h3 class="upgrade-title">{{ $__('premium.upgrade_title', 'Unlock Premium Services') }}</h3>
          <p class="upgrade-text">{{ $__('premium.upgrade_text', 'Upgrade to Premium for server side advanced tracking into multiple outPIPEs and more.') }}</p>
          <button class="upgrade-button" @click="showUpgradeModal = true">
            <Award class="upgrade-icon" />
            <span>{{ $__('premium.upgrade_button', 'Upgrade Now') }}</span>
          </button>
        </div>
      </div>
    </aside>
    
    <main class="content">
      <!-- Simple component rendering based on active tab -->
      <inPipeSettingsComponent 
        v-if="activeTab === 'settings'" 
        @settings-saved="handleSettingsSaved"
      />
      
      <inPipeUTMCoderComponent 
        v-if="activeTab === 'utm-coder'" 
        @utm-saved="handleUtmSaved"
      />
      
      <inPipeSubscriptionComponent 
        v-if="activeTab === 'subscription'" 
        @subscription-activated="handleSubscriptionActivated"
      />
    </main>
    
    <!-- Premium Upgrade Modal -->
    <div v-if="showUpgradeModal" class="upgrade-modal-backdrop">
      <div class="upgrade-modal">
        <div class="upgrade-modal-header">
          <h2>{{ $__('premium.upgrade_modal_title', 'Upgrade to inPIPE Premium') }}</h2>
          <button class="close-button" @click="showUpgradeModal = false">
            <X />
          </button>
        </div>
        <div class="upgrade-modal-content">
          <h3>{{ $__('premium.features_title', 'Premium Transmute Engine™ Service include:') }}</h3>
          <ul class="premium-features-list">
            <li><CheckCircle class="feature-icon" /> {{ $__('premium.feature_1', 'Full Transmute Engine™ Service') }}</li>
            <li><CheckCircle class="feature-icon" /> {{ $__('premium.feature_2', 'First party event tracking server') }}</li>
            <li><CheckCircle class="feature-icon" /> {{ $__('premium.feature_3', 'Track events into multiple endPIPEs - GA4, FB Ads and more') }}</li>
            <li><CheckCircle class="feature-icon" /> {{ $__('premium.feature_4', 'Advanced Connections Management') }}</li>
            <li><CheckCircle class="feature-icon" /> {{ $__('premium.feature_5', 'Event Queue and Processing') }}</li>
            <li><CheckCircle class="feature-icon" /> {{ $__('premium.feature_6', 'Usage Analytics and Statistics') }}</li>
          </ul>
          
          <div class="premium-cta">
            <a :href="premiumUrl" target="_blank" class="purchase-button">
              <ExternalLink class="purchase-icon" />
              <span>{{ $__('premium.purchase_button', 'Purchase Premium') }}</span>
            </a>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
/**
 * Free Application Script
 * Simple reactive state management with original look and feel
 */

import { ref, computed } from 'vue'
import { useToast } from 'vue-toastification'
import { $__ } from '@utils/inPipeTranslate.js'

// Import Lucide icons - restored from original App.vue
import {
  Settings, Link, Box, Award, Menu, X, CheckCircle, ExternalLink
} from 'lucide-vue-next'

// Import clean shared components  
import inPipeSettingsComponent from '@shared/inPipeSettingsComponent.vue'
import inPipeUTMCoderComponent from '@shared/inPipeUTMCoderComponent.vue'
import inPipeSubscriptionComponent from '@shared/inPipeSubscriptionComponent.vue'

// Simple toast instance
const toast = useToast()

// Simple reactive state
const activeTab = ref(getTabFromUrl())
const isMobileMenuOpen = ref(false)
const showUpgradeModal = ref(false)

// Simple config - using same structure as original App.vue
const logoUrl = computed(() => {
  return window.inPipeAssets?.logoUrl || 
         window.INPIPE_CONFIG?.logo_url || 
         window.inPipeData?.logoUrl || 
         ''
})

const premiumUrl = computed(() => {
  return window.inPipeData?.premiumUrl ||
         'https://seresa.io/transmute-engine-by-seresa'
})

/**
 * Get tab from URL or default to settings
 * 
 * @return {string} Active tab name
 * @since 1.0.0
 */
function getTabFromUrl() {
  const params = new URLSearchParams(window.location.search)
  const tab = params.get('tab')
  return ['settings', 'utm-coder', 'subscription'].includes(tab) ? tab : 'settings'
}

/**
 * Change active tab and update URL
 * 
 * @param {string} tabId - Tab to switch to
 * @since 1.0.0
 */
function changeTab(tabId) {
  activeTab.value = tabId
  
  // Update URL
  const url = new URL(window.location.href)
  url.searchParams.set('tab', tabId)
  window.history.pushState({}, '', url)
  
  // Close mobile menu
  isMobileMenuOpen.value = false
}

/**
 * Handle subscription activated event
 * 
 * @param {Object} subscriptionData - Subscription data
 * @since 1.0.0
 */
const handleSubscriptionActivated = (subscriptionData) => {
  // DEBUG_START
  console.log('[inPipe Free] Subscription activated:', subscriptionData)
  // DEBUG_END
  
  toast.success($__('notifications.subscription_activated', 'Subscription activated!'))
  
  // Note: In free version, this would typically show upgrade information
  // since actual premium activation happens at the server level
}

// Handle browser back/forward
window.addEventListener('popstate', () => {
  activeTab.value = getTabFromUrl()
})
</script>

<style scoped>
/* Layout - restored from original App.vue */
.layout {
	display: flex;
	height: 100vh;
	background-color: var(--color-background);
	position: relative;
}

.menu {
	width: 16rem;
	display: flex;
	flex-direction: column;
	background-color: white;
	box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
	z-index: 50;
}

.logo-section {
	padding: 1rem;
	border-bottom: 1px solid var(--color-steel-blue);
}

.logo-placeholder {
	width: 120px;
	height: 60px;
	display: flex;
	align-items: center;
	justify-content: center;
	background-color: var(--color-cool-gray);
	color: var(--color-slate);
	font-weight: bold;
	font-size: 1.25rem;
	border-radius: 4px;
}

.logo-container {
	display: flex;
	align-items: center;
	justify-content: center;
	width: 120px;
	margin: 0 auto;
}

.logo-img {
	width: 120px;
	height: auto;
	object-fit: contain;
}

.logo-text {
	display: block;
	text-align: center;
	width: 100%;
	font-size: 1.25rem;
	font-weight: 600;
	color: var(--color-slate);
}

.trademark {
	font-weight: 400;
	opacity: 0.6;
	font-size: 0.75em;
}

.free-badge {
	margin-top: 0.5rem;
	padding: 0.25rem 0.75rem;
	border-radius: 9999px;
	font-size: 0.75rem;
	font-weight: 600;
	text-transform: uppercase;
	background-color: var(--color-cool-gray);
	color: var(--color-slate);
}

.nav-list {
	list-style: none;
	margin: 1rem 0 0 0;
	padding: 0;
	width: 100%;
}

.nav-list li {
	width: 100%;
}

.tab-item {
	display: flex;
	align-items: center;
	gap: 0.75rem;
	padding: 0.75rem 1rem;
	color: var(--color-slate);
	cursor: pointer;
	transition: all 0.2s;
	text-decoration: none;
	width: 100%;
	box-sizing: border-box;
	font-size: 1.125rem;
}

.tab-item:hover {
	background-color: var(--color-cool-gray);
}

.is-active .tab-item {
	font-weight: 600;
	border-right: 4px solid var(--tab-accent, var(--color-primary));
	color: var(--tab-accent, var(--color-primary));
	background-color: var(--tab-bg, rgba(222, 49, 99, 0.08));
}

[data-tab="settings"].is-active { --tab-accent: #94a3b8; --tab-bg: rgba(148, 163, 184, 0.08); }
[data-tab="utm-coder"].is-active { --tab-accent: #de3163; --tab-bg: rgba(222, 49, 99, 0.08); }
[data-tab="subscription"].is-active { --tab-accent: #64748b; --tab-bg: rgba(100, 116, 139, 0.08); }

.tab-icon {
	width: 1.25rem;
	height: 1.25rem;
	flex-shrink: 0;
}

.content {
	flex: 1;
	padding: 2rem;
	overflow-y: auto;
}

/* Upgrade section - restored from original */
.upgrade-container {
	margin-top: auto;
	padding: 1rem;
}

.upgrade-box {
	background-color: rgba(222, 49, 99, 0.08);
	border: 1px solid rgba(222, 49, 99, 0.2);
	border-radius: 0.5rem;
	padding: 1rem;
	text-align: center;
}

.upgrade-title {
	font-size: 1.125rem;
	font-weight: 600;
	color: var(--color-primary);
	margin-bottom: 0.5rem;
}

.upgrade-text {
	font-size: 0.875rem;
	color: var(--color-slate);
	margin-bottom: 1rem;
}

.upgrade-button {
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 0.5rem;
	width: 100%;
	background-color: var(--color-primary);
	color: white;
	border: none;
	border-radius: 0.375rem;
	padding: 0.625rem 1rem;
	font-size: 0.875rem;
	font-weight: 600;
	cursor: pointer;
	transition: background-color 0.2s;
}

.upgrade-button:hover {
	background-color: var(--color-primary-dark);
}

.upgrade-icon {
	width: 1rem;
	height: 1rem;
}

/* Premium Upgrade Modal - restored from original */
.upgrade-modal-backdrop {
	position: fixed;
	top: 0;
	left: 0;
	right: 0;
	bottom: 0;
	background-color: rgba(0, 0, 0, 0.5);
	display: flex;
	align-items: center;
	justify-content: center;
	z-index: 100;
}

.upgrade-modal {
	background-color: white;
	border-radius: 0.5rem;
	width: 90%;
	max-width: 600px;
	max-height: 90vh;
	overflow-y: auto;
	box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
}

.upgrade-modal-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 1.5rem;
	border-bottom: 1px solid var(--color-cool-gray);
}

.upgrade-modal-header h2 {
	font-size: 1.5rem;
	font-weight: 600;
	color: var(--color-slate);
	margin: 0;
}

.close-button {
	background: none;
	border: none;
	color: var(--color-slate);
	cursor: pointer;
	padding: 0.25rem;
}

.upgrade-modal-content {
	padding: 1.5rem;
}

.upgrade-modal-content h3 {
	font-size: 1.25rem;
	font-weight: 600;
	color: var(--color-slate);
	margin-top: 0;
	margin-bottom: 1rem;
}

.premium-features-list {
	list-style: none;
	padding: 0;
	margin: 0 0 2rem 0;
}

.premium-features-list li {
	display: flex;
	align-items: center;
	gap: 0.75rem;
	padding: 0.5rem 0;
	font-size: 1rem;
}

.feature-icon {
	width: 1.25rem;
	height: 1.25rem;
	color: var(--color-primary);
}

.premium-cta {
	text-align: center;
	margin-top: 2rem;
}

.purchase-button {
	display: inline-flex;
	align-items: center;
	gap: 0.5rem;
	background-color: var(--color-primary);
	color: white;
	border: none;
	border-radius: 0.375rem;
	padding: 0.75rem 1.5rem;
	font-size: 1rem;
	font-weight: 600;
	cursor: pointer;
	text-decoration: none;
	transition: background-color 0.2s;
}

.purchase-button:hover {
	background-color: var(--color-primary-dark);
}

.purchase-icon {
	width: 1.25rem;
	height: 1.25rem;
}

/* Mobile Menu Toggle - restored from original */
.mobile-menu-toggle {
	display: none;
	position: fixed;
	top: 46px;
	right: 1rem;
	z-index: 60;
	padding: 0.5rem;
	background-color: white;
	border: 1px solid var(--color-steel-blue);
	border-radius: 0.375rem;
	cursor: pointer;
	margin-top: 0.5rem;
}

.toggle-icon {
	width: 1.5rem;
	height: 1.5rem;
	color: var(--color-slate);
}

.sr-only {
	position: absolute;
	width: 1px;
	height: 1px;
	padding: 0;
	margin: -1px;
	overflow: hidden;
	clip: rect(0, 0, 0, 0);
	white-space: nowrap;
	border: 0;
}

/* Responsive Styles - restored from original */
@media (max-width: 868px) {

	.mobile-menu-toggle {
		display: block;
	}

	.menu {
		position: fixed;
		left: -16rem;
		top: 46px;
		bottom: 0;
		transition: left 0.3s ease-in-out;
		height: calc(100vh - 46px);
	}

	.menu-open {
		left: 0;
	}

	.content {
		margin-left: 0;
		width: 100%;
	}
}

/* Utility classes for flexbox */
.flex {
	display: flex;
}

.flex-col {
	flex-direction: column;
}

.items-center {
	align-items: center;
}

.text-center {
	text-align: center;
}

.font-semibold {
	font-weight: 600;
}

.text-lg {
	font-size: 1.125rem;
}

.pt-0 {
	padding-top: 0;
}

.w-auto {
	width: auto;
}

.h-auto {
	height: auto;
}

/* Box-sizing */
* {
	box-sizing: border-box;
}
</style>
