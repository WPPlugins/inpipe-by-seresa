<!--
/**
 * inPIPE UTM Coder Component - Free Version
 *
 * Clean UTM parameter generator with no premium dependencies or view switching.
 * Handles UTM parameter generation, storage, and basic management for free version.
 *
 * @package InPipe
 * @subpackage Free/Shared
 * @since 1.0.0
 * @author Seresa
 * @license GPL-2.0+
 * @link https://seresa.io
 */
-->

<template>
  <div class="utm-coder-container">
    <!-- Security Check Failed Message -->
    <div v-if="securityCheckFailed" class="security-warning">
      <inPipeBaseCard>
        <div class="text-center">
          <inPipeBaseText variant="danger" tag="h2">
            {{ $__("common.access_denied", "Access Denied") }}
          </inPipeBaseText>
          <div class="text-group">
            <inPipeBaseText>
              {{ $__("common.permission_error", "You don't have permission to access this component directly.") }}
            </inPipeBaseText>
            <inPipeBaseText>
              {{ $__("common.use_main_interface", "Please use the main application interface.") }}
            </inPipeBaseText>
          </div>
        </div>
      </inPipeBaseCard>
    </div>

    <div v-else class="utm-coder-content">
      <!-- Header Card -->
      <inPipeBaseCard>
        <div class="text-center">
          <inPipeBaseText variant="title" tag="h2" class="main-title">
            {{ $__("components.utm_coder.title", "UTM Parameter Generator") }}
          </inPipeBaseText>
          <div class="text-group">
            <inPipeBaseText>
              {{ $__("components.utm_coder.description", "Generate and encode your UTM URL tracking parameters.") }}
            </inPipeBaseText>
            <inPipeBaseText>
              {{ $__("components.utm_coder.additional_desc", "Build your marketing URLs with correct UTM parameters for better analytics tracking.") }}
            </inPipeBaseText>
            <inPipeBaseText variant="accent">
              {{ $__("components.utm_coder.tagline", "Optimize your campaign tracking!") }}
            </inPipeBaseText>
          </div>
        </div>
      </inPipeBaseCard>

      <!-- URL Display Card -->
      <inPipeBaseCard class="mt-6">
        <div class="url-display-header">
          <div>
            <inPipeBaseText variant="title" tag="h2">
              {{ $__("components.utm_coder.url_section.title", "Generated URLs") }}
            </inPipeBaseText>
            <inPipeBaseText variant="description">
              {{ $__("components.utm_coder.url_section.description", "View and copy your generated tracking URLs") }}
            </inPipeBaseText>
          </div>
          <inPipeBaseButton
              v-if="generatedUrl"
              variant="primary"
              @click="handleSaveUTM"
              :disabled="!hasUnsavedChanges || isSaving"
              class="save-utm-button"
            >
            <div class="button-content">
              <span class="button-icon">{{ isSaving ? '⏳' : '💾' }}</span>
              <span>
                {{ isSaving 
                  ? $__("components.utm_coder.url_section.saving_button", "Saving...") 
                  : $__("components.utm_coder.url_section.save_button", "Save UTM") 
                }}
              </span>
            </div>
          </inPipeBaseButton>
        </div>

        <!-- Saved Message -->
        <div v-if="savedMessage" class="saved-message">
          <inPipeBaseText variant="success" class="flex-row">
            <span class="success-icon">✅</span>
            {{ $__("components.utm_coder.url_section.save_success", "UTM URL Saved Successfully!") }}
          </inPipeBaseText>
        </div>

        <div class="urls-container">
          <!-- Generated URL -->
          <div class="url-section">
            <div class="url-header">
              <h3 class="url-title">
                {{ $__("components.utm_coder.url_section.generated_url", "Generated URL") }}
              </h3>
              <inPipeBaseButton
                variant="slate"
                size="small"
                @click="handleCopy('generated', generatedUrl)"
                :disabled="!generatedUrl"
                class="copy-button"
              >
                <div class="button-content">
                  <span class="button-icon">{{ copied.generated ? '✅' : '📋' }}</span>
                  <span>{{ copied.generated ? $__("common.copied", "Copied!") : $__("common.copy", "Copy") }}</span>
                </div>
              </inPipeBaseButton>
            </div>
            <div class="url-content">
              {{ generatedUrl || $__("components.utm_coder.url_section.empty_url", "Add UTM parameters to generate a URL") }}
            </div>
          </div>

          <!-- Coded URL -->
          <div class="url-section">
            <div class="url-header">
              <h3 class="url-title">
                {{ $__("components.utm_coder.url_section.coded_url", "Coded UTM URL") }}
              </h3>
              <inPipeBaseButton
                variant="slate"
                size="small"
                @click="handleCopy('coded', codedUrl)"
                :disabled="!codedUrl"
                class="copy-button"
              >
                <div class="button-content">
                  <span class="button-icon">{{ copied.coded ? '✅' : '📋' }}</span>
                  <span>{{ copied.coded ? $__("common.copied", "Copied!") : $__("common.copy", "Copy") }}</span>
                </div>
              </inPipeBaseButton>
            </div>
            <div class="url-content">
              {{ codedUrl || $__("components.utm_coder.url_section.empty_coded_url", "Add UTM parameters to generate a coded URL") }}
            </div>
          </div>
        </div>
      </inPipeBaseCard>

      <!-- UTM Parameters Card -->
      <inPipeBaseCard class="mt-6">
        <div class="card-header">
          <div>
            <inPipeBaseText variant="title" tag="h2">
              {{ $__("components.utm_coder.params_section.title", "UTM Parameters") }}
            </inPipeBaseText>
            <inPipeBaseText variant="description">
              {{ $__("components.utm_coder.params_section.description", "Configure your UTM tracking parameters") }}
            </inPipeBaseText>
          </div>
          <inPipeBaseButton
            variant="ghost"
            size="small"
            @click="clearAllParams"
            class="reset-button"
          >
            <div class="button-content">
              <span class="button-icon">🔄</span>
              <span>{{ $__("components.utm_coder.params_section.reset_all", "Reset All") }}</span>
            </div>
          </inPipeBaseButton>
        </div>

        <div class="utm-params">
          <div
            v-for="(value, key) in utmParams"
            :key="key"
            class="param-group"
          >
            <div class="param-header">
              <inPipeBaseText class="param-label">utm_{{ key }}</inPipeBaseText>
              <inPipeBaseButton
                variant="ghost"
                size="small"
                @click="toggleInputMode(key)"
                class="toggle-button"
              >
                <span>
                  {{ manualMode[key] 
                    ? $__("components.utm_coder.params_section.use_dropdown", "Use Dropdown")
                    : $__("components.utm_coder.params_section.manual_input", "Manual Input")
                  }}
                </span>
              </inPipeBaseButton>
            </div>

            <inPipeBaseInput
              v-if="manualMode[key]"
              :id="`utm_${key}`"
              v-model="utmParams[key]"
              :placeholder="`Enter utm_${key}`"
              :maxLength="255"
              class="param-input"
            />
            <inPipeBaseSelect
              v-else
              :id="`utm_${key}`"
              v-model="utmParams[key]"
              :placeholder="`Select ${key}`"
              :options="utmOptions[key].map((opt) => ({ value: opt, label: opt }))"
              class="param-select"
            />
          </div>
        </div>
      </inPipeBaseCard>

      <!-- Custom Parameters Card -->
      <inPipeBaseCard class="mt-6">
        <inPipeBaseText variant="title" tag="h2">
          {{ $__("components.utm_coder.custom_params.title", "Custom Parameters") }}
        </inPipeBaseText>
        <inPipeBaseText variant="description">
          {{ $__("components.utm_coder.custom_params.description", "Add additional tracking parameters") }}
        </inPipeBaseText>

        <div class="custom-params">
          <div class="params-header">
            <inPipeBaseButton
              v-if="customParams.length < maxCustomParams"
              variant="primary"
              @click="addCustomParam"
              class="add-param-button"
            >
              <div class="button-content">
                <span class="button-icon">➕</span>
                <span>{{ $__("components.utm_coder.custom_params.add_button", "Add Custom Parameter") }}</span>
              </div>
            </inPipeBaseButton>
            <inPipeBaseText variant="description" class="param-limit">
              {{ $__("components.utm_coder.custom_params.max_limit", "Maximum 3 custom parameters allowed") }}
            </inPipeBaseText>
          </div>

          <div
            v-for="(param, index) in customParams"
            :key="index"
            class="param-row"
          >
            <inPipeBaseInput
              :id="`param_${index}_key`"
              v-model="param.key"
              :placeholder="$__('components.utm_coder.custom_params.param_key', 'Parameter key')"
              class="param-key-input"
            />
            <inPipeBaseInput
              :id="`param_${index}_value`"
              v-model="param.value"
              :placeholder="$__('components.utm_coder.custom_params.param_value', 'Parameter value')"
              class="param-value-input"
            />
            <inPipeBaseButton
              variant="ghost"
              size="small"
              @click="removeCustomParam(index)"
              class="delete-button"
            >
              <span class="button-icon">🗑️</span>
            </inPipeBaseButton>
          </div>
        </div>
      </inPipeBaseCard>

      <!-- Stored UTMs Card -->
      <inPipeBaseCard class="mt-6">
        <inPipeBaseText variant="title" tag="h2">
          {{ $__("components.utm_coder.stored_utms.title", "Stored UTM URLs") }}
        </inPipeBaseText>
        <inPipeBaseText variant="description">
          {{ $__("components.utm_coder.stored_utms.description", "Previously generated UTM URLs") }}
        </inPipeBaseText>

        <inPipeBaseText
          v-if="storedUtms.length > 0 && !utmProcessingEnabled"
          class="utm-warning"
        >
          {{ $__("components.utm_coder.stored_utms.processing_warning", "🔴 To activate UTM processing, switch ON in the Settings tab") }}
        </inPipeBaseText>

        <div class="stored-utms">
          <div v-for="utm in storedUtms" :key="utm.id" class="utm-item">
            <div class="utm-urls">
              <div class="utm-url-row">
                <span class="url-label">{{ $__("components.utm_coder.stored_utms.full_url", "Full URL:") }}</span>
                <code class="url-code">{{ utm.fullUrl }}</code>
                <div class="url-actions">
                  <inPipeBaseButton
                    variant="ghost"
                    size="small"
                    @click="handleCopy(`${utm.id}-full`, utm.fullUrl)"
                    class="action-button"
                  >
                    <span class="button-icon">{{ copied[`${utm.id}-full`] ? '✅' : '📋' }}</span>
                  </inPipeBaseButton>
                  <inPipeBaseButton
                    variant="ghost"
                    size="small"
                    @click="handleEdit(utm)"
                    class="action-button edit"
                  >
                    <span class="button-icon">✏️</span>
                  </inPipeBaseButton>
                  <inPipeBaseButton
                    variant="ghost"
                    size="small"
                    @click="handleDelete(utm.id)"
                    class="action-button delete"
                  >
                    <span class="button-icon">🗑️</span>
                  </inPipeBaseButton>
                </div>
              </div>
              <div class="utm-url-row">
                <span class="url-label">{{ $__("components.utm_coder.stored_utms.coded_url", "Coded URL:") }}</span>
                <code class="url-code">{{ utm.codedUrl }}</code>
                <div class="url-actions">
                  <inPipeBaseButton
                    variant="ghost"
                    size="small"
                    @click="handleCopy(`${utm.id}-coded`, utm.codedUrl)"
                    class="action-button"
                  >
                    <span class="button-icon">{{ copied[`${utm.id}-coded`] ? '✅' : '📋' }}</span>
                  </inPipeBaseButton>
                </div>
              </div>
            </div>

            <div class="utm-footer">
              <span class="utm-date">
                {{ $__("components.utm_coder.stored_utms.created_date", "Created:") }} {{ formatDate(utm.createdAt) }}
              </span>
            </div>
          </div>

          <div v-if="!storedUtms || storedUtms.length === 0" class="no-utms">
            <inPipeBaseText>
              {{ $__("components.utm_coder.stored_utms.no_utms", "No stored UTM URLs found. Generate a new one to get started.") }} 🚀
              <br />
              {{ $__("components.utm_coder.stored_utms.switch_reminder", "And when you are ready, switch ON the UTM processing in the Settings tab.") }}
            </inPipeBaseText>
          </div>
        </div>
      </inPipeBaseCard>
    </div>
  </div>
</template>

<script setup>
/**
 * UTM Coder Component Script - Free Version
 * Clean UTM generation logic with no premium dependencies
 */

import { ref, computed, watch, onMounted, onBeforeMount, getCurrentInstance, nextTick } from "vue";
import { useToast } from "vue-toastification";
import { $__ } from "@utils/inPipeTranslate.js";
import api from "@utils/inPipeAxios.js";
import API_ENDPOINTS, { PARAM_NAMES } from '@utils/inPipeApiEndpoints.js';

// Import clean base components
import inPipeBaseCard from "@base/inPipeBaseCard.vue";
import inPipeBaseText from "@base/inPipeBaseText.vue";
import inPipeBaseInput from "@base/inPipeBaseInput.vue";
import inPipeBaseButton from "@base/inPipeBaseButton.vue";
import inPipeBaseSelect from "@base/inPipeBaseSelect.vue";

// Define emits for parent communication
const emit = defineEmits(['utm-saved']);

// Toast instance
const toast = useToast();

// Security check state
const securityCheckFailed = ref(false);

// Debounce timer and saving state
const saveDebounceTimer = ref(null);
const isSaving = ref(false);

// Constants
const BASE_URL = (window.inPipeData?.baseUrl || "").replace(/\/$/, "") + "/";
const maxCustomParams = 3;

// UTM Options
const utmOptions = {
  source: ["google", "facebook", "twitter", "linkedin", "email", "newsletter", "direct", "referral"],
  medium: ["cpc", "display", "social", "email", "affiliate", "referral", "banner", "newsletter"],
  campaign: ["summer_sale", "product_launch", "brand_awareness", "retargeting", "newsletter", "webinar"],
  term: ["marketing", "sales", "product", "brand", "service"],
  content: ["textlink", "image", "banner", "sidebar", "popup"],
  id: ["campaign001", "promo002", "summer2025", "winter2025"],
};

// Initial state for comparison
const initialState = {
  utmParams: {
    source: "",
    medium: "",
    campaign: "",
    term: "",
    content: "",
    id: "",
  },
  customParams: [{ key: "", value: "" }],
};

// Component state - simple reactive variables
const utmParams = ref({ ...initialState.utmParams });
const manualMode = ref({
  source: false,
  medium: false,
  campaign: false,
  term: false,
  content: false,
  id: false,
});
const customParams = ref([...initialState.customParams]);
const copied = ref({});
const generatedUrl = ref("");
const codedUrl = ref("");
const storedUtms = ref([]);
const savedMessage = ref(false);
const utmProcessingEnabled = ref(false);
const editingUtmId = ref(null);

/**
 * Perform security check
 * 
 * @return {boolean} True if security check passes
 * @since 1.0.0
 */
const performSecurityCheck = () => {
  if (!window.inPipeData) {
    securityCheckFailed.value = true;
    return false;
  }
  return true;
};

/**
 * Check if there are unsaved changes
 * 
 * @return {boolean} True if there are unsaved changes
 * @since 1.0.0
 */
const hasUnsavedChanges = computed(() => {
  // Check UTM parameters
  const utmParamChanged = Object.keys(utmParams.value).some(
    (key) => utmParams.value[key] !== initialState.utmParams[key],
  );

  // Check custom parameters
  const customParamsChanged =
    customParams.value.length !== initialState.customParams.length ||
    customParams.value.some(
      (param, index) =>
        param.key !== (initialState.customParams[index]?.key || "") ||
        param.value !== (initialState.customParams[index]?.value || ""),
    ) ||
    customParams.value.some(param => param.key && param.value);

  return utmParamChanged || customParamsChanged;
});

/**
 * Clear all parameters
 * 
 * @param {boolean} showToast - Whether to show toast notification
 * @since 1.0.0
 */
const clearAllParams = (showToast = true) => {
  Object.keys(utmParams.value).forEach((key) => {
    utmParams.value[key] = "";
  });

  Object.keys(manualMode.value).forEach((key) => {
    manualMode.value[key] = false;
  });

  customParams.value = [{ key: "", value: "" }];
  generatedUrl.value = "";
  codedUrl.value = "";

  if (showToast) {
    toast.info($__("components.utm_coder.notifications.all_cleared", "All parameters cleared."));
  }
};

/**
 * Generate coded URL
 * 
 * @return {string} Generated coded URL
 * @since 1.0.0
 */
const generateCodedUrl = () => {
  if (editingUtmId.value) {
    const randomNum = Math.floor(Math.random() * 90000000) + 10000000;
    return `${BASE_URL}?${editingUtmId.value}=${randomNum}`;
  }
  
  const chars = '0123456789abcdefghijklmnopqrstuvwxyz';
  const randomChars = Array.from({length: 4}, () => chars[Math.floor(Math.random() * chars.length)]).join('');
  const randomNum = Math.floor(Math.random() * 90000000) + 10000000;
  return `${BASE_URL}?u${randomChars}=${randomNum}`;
};

/**
 * Generate URLs based on current parameters
 * 
 * @since 1.0.0
 */
const generateUrls = () => {
  const utmString = Object.entries(utmParams.value)
    .filter(([_, value]) => value)
    .map(([key, value]) => `utm_${key}=${encodeURIComponent(value)}`)
    .join("&");

  const customParamsString = customParams.value
    .filter((param) => param.key && param.value)
    .map(
      (param) =>
        `${encodeURIComponent(param.key)}=${encodeURIComponent(param.value)}`,
    )
    .join("&");

  const allParams = [utmString, customParamsString].filter(Boolean).join("&");

  generatedUrl.value = allParams ? `${BASE_URL}?${allParams}` : BASE_URL;

  if (allParams) {
    codedUrl.value = generateCodedUrl();
  } else {
    codedUrl.value = "";
  }
};

/**
 * Toggle input mode between dropdown and manual
 * 
 * @param {string} field - Field name to toggle
 * @since 1.0.0
 */
const toggleInputMode = (field) => {
  manualMode.value[field] = !manualMode.value[field];
  utmParams.value[field] = "";
};

/**
 * Handle copy to clipboard
 * 
 * @param {string} type - Type of copy action
 * @param {string} url - URL to copy
 * @since 1.0.0
 */
const handleCopy = async (type, url) => {
  if (!url) return;

  try {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      await navigator.clipboard.writeText(url);
    } else {
      // Fallback method
      const textArea = document.createElement("textarea");
      textArea.value = url;
      textArea.style.position = "fixed";
      textArea.style.opacity = "0";
      document.body.appendChild(textArea);
      textArea.focus();
      textArea.select();

      const successful = document.execCommand("copy");
      document.body.removeChild(textArea);

      if (!successful) {
        throw new Error("execCommand copy failed");
      }
    }

    copied.value[type] = true;
    setTimeout(() => {
      copied.value[type] = false;
    }, 2000);
  } catch (err) {
    // DEBUG_START
    console.error("[inPipe UTM] Copy to clipboard error:", err);
    // DEBUG_END

    toast.error($__("components.utm_coder.notifications.copy_error", "Failed to copy URL"));
  }
};

/**
 * Add custom parameter
 * 
 * @since 1.0.0
 */
const addCustomParam = () => {
  if (customParams.value.length < maxCustomParams) {
    customParams.value.push({ key: "", value: "" });
  } else {
    toast.info($__("components.utm_coder.notifications.param_limit", "Maximum 3 custom parameters allowed."));
  }
};

/**
 * Remove custom parameter
 * 
 * @param {number} index - Index of parameter to remove
 * @since 1.0.0
 */
const removeCustomParam = (index) => {
  customParams.value = customParams.value.filter((_, i) => i !== index);
};

/**
 * Handle edit UTM
 * 
 * @param {Object} utm - UTM object to edit
 * @since 1.0.0
 */
const handleEdit = async (utm) => {
  // Reset all UTM params
  Object.keys(utmParams.value).forEach((key) => {
    utmParams.value[key] = "";
  });

  // Fill in existing UTM params
  Object.keys(utm.params).forEach((key) => {
    if (utmParams.value.hasOwnProperty(key)) {
      utmParams.value[key] = utm.params[key] || "";

      // Switch to manual mode if value not in dropdown
      if (!utmOptions[key]?.includes(utm.params[key])) {
        manualMode.value[key] = true;
      }
    }
  });

  // Restore custom parameters
  if (utm.customParams && utm.customParams.length > 0) {
    customParams.value = [...utm.customParams];
  } else {
    customParams.value = [{ key: "", value: "" }];
  }

  editingUtmId.value = utm.id;
  await generateUrls();

  // Scroll to parameters section
  document.querySelector(".utm-params")?.scrollIntoView({ behavior: "smooth" });
  toast.info("UTM parameters loaded for editing.");
};

/**
 * Fetch stored UTMs from server
 * 
 * @since 1.0.0
 */
const fetchStoredUtms = async () => {
  // DEBUG_START
  console.log('[inPipe UTM] Fetching stored UTMs...');
  // DEBUG_END
  
  try {
    const response = await api.get(API_ENDPOINTS.UTM_FETCH);
    
    // DEBUG_START
    console.log('[inPipe UTM] Raw API response:', response);
    // DEBUG_END
    
    let rawData = [];
    if (response && response.data) {
      if (response.data.data && Array.isArray(response.data.data.records)) {
        rawData = response.data.data.records;
      } else if (Array.isArray(response.data)) {
        rawData = response.data;
      }
    }
    
    const utmData = Array.isArray(rawData) ? rawData : [];
    
    // Check for valid UTM structure
    const validUtms = utmData.filter(utm => 
      utm && 
      (utm.id !== null && utm.id !== undefined) && 
      (utm.params || utm.fullUrl || utm.codedUrl)
    );
    
    const newArray = validUtms.map((utm, index) => {
      let fullUrl = utm.fullUrl || utm.url;
      
      // Generate fullUrl if it doesn't exist but we have params
      if (!fullUrl && utm.params) {
        const utmParams = Object.entries(utm.params)
          .filter(([key, value]) => value && key !== 'id')
          .map(([key, value]) => `utm_${key}=${encodeURIComponent(value)}`)
          .join('&');
          
        const customParams = Array.isArray(utm.customParams) ? utm.customParams
          .filter(param => param.key && param.value)
          .map(param => `${encodeURIComponent(param.key)}=${encodeURIComponent(param.value)}`)
          .join('&') : '';
        
        const allParams = [utmParams, customParams].filter(Boolean).join('&');
        fullUrl = allParams ? `${BASE_URL}?${allParams}` : BASE_URL;
      }
      
      // Create a unique identifier if ID is 0 or problematic
      let uniqueId = utm.id;
      if (utm.id === 0 || utm.id === null || utm.id === undefined) {
        // Create a unique ID based on content and timestamp
        uniqueId = `utm_${Date.now()}_${index}`;
      }
      
      return { 
        ...utm, 
        id: uniqueId,
        fullUrl,
        // Ensure we have a codedUrl
        codedUrl: utm.codedUrl || generateCodedUrl()
      };
    });
    
    storedUtms.value = newArray;
    
    // DEBUG_START
    console.log('[inPipe UTM] Loaded UTMs:', storedUtms.value.length);
    console.log('[inPipe UTM] UTM data:', storedUtms.value);
    // DEBUG_END
    
    return storedUtms.value;
  } catch (error) {
    // DEBUG_START
    console.error('[inPipe UTM] Error fetching stored UTMs:', error);
    // DEBUG_END
    
    toast.error($__("components.utm_coder.notifications.load_error", "Failed to load stored UTM URLs"));
    storedUtms.value = [];
    return [];
  }
};

/**
 * Handle delete UTM
 * 
 * @param {string} utmId - UTM ID to delete
 * @since 1.0.0
 */
const handleDelete = async (utmId) => {
  try {
    const result = await api.post(API_ENDPOINTS.UTM_DELETE, {
      [PARAM_NAMES.UTM_ID]: utmId,
    });

    const success = result?.data?.success || result?.success || false;

    if (success) {
      storedUtms.value = storedUtms.value.filter(utm => utm.id !== utmId);
      toast.success($__("components.utm_coder.stored_utms.delete_success", "UTM URL deleted successfully"));
      
      try {
        await fetchStoredUtms();
      } catch (err) {
        // DEBUG_START
        console.error("[inPipe UTM] Error fetching UTMs after delete:", err);
        // DEBUG_END
      }
      
      if (editingUtmId.value === utmId) {
        editingUtmId.value = null;
        clearAllParams(false);
      }
    } else {
      const errorMessage = result?.data?.message || result?.message || "Failed to delete UTM URL";
      throw new Error(errorMessage);
    }
  } catch (error) {
    // DEBUG_START
    console.error("[inPipe UTM] Error deleting UTM:", error);
    // DEBUG_END
    
    toast.error(error.message || $__("components.utm_coder.stored_utms.delete_error", "Failed to delete UTM URL"));
  }
};

/**
 * Handle save UTM button click with debouncing
 * 
 * @since 1.0.0
 */
 const handleSaveUTM = () => {
  // Clear any existing timer
  if (saveDebounceTimer.value) {
    clearTimeout(saveDebounceTimer.value);
  }

  // Prevent multiple rapid clicks
  if (isSaving.value) {
    // DEBUG_START
    console.log("[inPipe UTM] Save ignored - already processing");
    // DEBUG_END
    return;
  }

  // Set debounce timer
  saveDebounceTimer.value = setTimeout(async () => {
    await performSave();
  }, 300); // 300ms debounce delay
};

/**
 * Perform the actual save operation
 * 
 * @since 1.0.0
 */
const performSave = async () => {
  if (!generatedUrl.value || !hasUnsavedChanges.value || isSaving.value) {
    return;
  }

  try {
    isSaving.value = true;

    // DEBUG_START
    console.log('[inPipe UTM] Saving UTM...');
    // DEBUG_END

    // Sanitize UTM params
    Object.keys(utmParams.value).forEach((key) => {
      const original = utmParams.value[key];
      utmParams.value[key] = sanitizeUtmValue(original);
    });

    // Sanitize custom params
    customParams.value = customParams.value.map((param) => ({
      key: sanitizeUtmValue(param.key),
      value: sanitizeUtmValue(param.value),
    }));

    const utmData = {
      id: editingUtmId.value || "",
      url: generatedUrl.value,
      codedUrl: codedUrl.value,
      params: { ...utmParams.value },
      customParams: customParams.value.filter((param) => param.key && param.value),
    };

    const result = await api.post(API_ENDPOINTS.UTM_SAVE, {
      [PARAM_NAMES.UTM_DATA]: utmData,
    });

    const success = result?.data?.success || (result?.data?.data?.success ?? false);

    if (success) {
      toast.success($__("components.utm_coder.notifications.save_success", "UTM URL saved successfully!"));
      
      await fetchStoredUtms();
      
      // ✅ NEW: Clear form after successful save
      clearFormAfterSave();
      
      // Emit to parent
      emit('utm-saved', utmData);
    } else {
      throw new Error("Failed to save UTM URL");
    }
  } catch (error) {
    // DEBUG_START
    console.error('[inPipe UTM] Error saving UTM:', error);
    // DEBUG_END

    toast.error($__("components.utm_coder.notifications.save_error", "Failed to save UTM URL - try again"));
  } finally {
    isSaving.value = false;
  }
};

/**
 * Clear form after successful save
 * 
 * @since 1.0.0
 */
const clearFormAfterSave = () => {
  // Reset UTM parameters to initial state
  Object.keys(utmParams.value).forEach((key) => {
    utmParams.value[key] = initialState.utmParams[key];
  });

  // Reset custom parameters to initial state
  customParams.value = [...initialState.customParams];

  // Reset manual mode
  Object.keys(manualMode.value).forEach((key) => {
    manualMode.value[key] = false;
  });

  // Clear editing state
  editingUtmId.value = null;

  // Clear URLs (these will be regenerated by the watcher)
  generatedUrl.value = "";
  codedUrl.value = "";

  // DEBUG_START
  console.log('[inPipe UTM] Form cleared after save');
  // DEBUG_END
};

/**
 * Sanitize UTM value
 * 
 * @param {string} value - Value to sanitize
 * @return {string} Sanitized value
 * @since 1.0.0
 */
const sanitizeUtmValue = (value) => {
  if (typeof value !== "string") return "";
  return value.replace(/[<>"'&?#`\\%]/g, "_");
};

/**
 * Load settings from server
 * 
 * @since 1.0.0
 */
const loadSettings = async () => {
  try {
    if (securityCheckFailed.value) {
      utmProcessingEnabled.value = false;
      return;
    }

    const response = await api.get(API_ENDPOINTS.SETTINGS);
    const responseData = response?.data?.data || response?.data || response;

    let processingEnabled = false;

    if (responseData && typeof responseData === "object") {
      if ("utm_processing_enabled" in responseData) {
        processingEnabled = !!responseData.utm_processing_enabled;
      } else if (responseData.settings && "utm_processing_enabled" in responseData.settings) {
        processingEnabled = !!responseData.settings.utm_processing_enabled;
      }
    }

    utmProcessingEnabled.value = processingEnabled;

    // DEBUG_START
    console.log("[inPipe UTM] UTM processing setting loaded:", { enabled: processingEnabled });
    // DEBUG_END
  } catch (error) {
    // DEBUG_START
    console.error("[inPipe UTM] Error loading settings:", error);
    // DEBUG_END

    toast.error($__("components.utm_coder.settings.load_error", "Failed to load settings. Please refresh the page."));
    utmProcessingEnabled.value = false;
  }
};

/**
 * Format date for display
 * 
 * @param {string} dateStr - Date string to format
 * @return {string} Formatted date
 * @since 1.0.0
 */
const formatDate = (dateStr) => {
  try {
    const locale = getCurrentInstance()?.appContext.config.globalProperties.$locale || "en-US";
    const date = new Date(dateStr);
    return new Intl.DateTimeFormat(locale, {
      day: "2-digit",
      month: "short",
      year: "numeric",
      hour: "2-digit",
      minute: "2-digit",
      hour12: false,
    }).format(date);
  } catch (error) {
    return dateStr;
  }
};

// Watch for changes to update URLs
watch(
  [utmParams, customParams],
  () => {
    generateUrls();
  },
  { deep: true },
);

// Lifecycle hooks
onBeforeMount(() => {
  performSecurityCheck();
});

onMounted(async () => {
  if (!storedUtms.value) {
    storedUtms.value = [];
  }
  
  await nextTick();
  
  if (!securityCheckFailed.value) {
    try {
      await loadSettings();
      
      let attempts = 0;
      const maxAttempts = 3;
      
      storedUtms.value = [];
      await nextTick();
      
      while (attempts < maxAttempts) {
        attempts++;
        try {
          const utms = await fetchStoredUtms();
          if (Array.isArray(storedUtms.value)) {
            break;
          }
          
          if (attempts < maxAttempts) {
            await new Promise(resolve => setTimeout(resolve, 500));
          }
        } catch (err) {
          if (attempts < maxAttempts) {
            await new Promise(resolve => setTimeout(resolve, 500));
          }
        }
      }
      
      if (!Array.isArray(storedUtms.value)) {
        storedUtms.value = [];
      }
    } catch (error) {
      // DEBUG_START
      console.error('[inPipe UTM] Initialization error:', error);
      // DEBUG_END

      toast.error($__("components.utm_coder.notifications.init_error", "Error initializing UTM Coder. Please refresh the page."));
    }
  }
});
</script>

<style scoped>
/**
 * UTM Coder Component Styles
 * Clean styling for free version with emoji icons
 */

.utm-coder-container {
  max-width: 1200px;
  margin: 0 auto;
}

.utm-coder-content {
  space-y: 1.5rem;
}

.main-title {
  font-size: 2rem;
  margin-bottom: 1rem;
}

.text-center {
  text-align: center;
}

.text-group {
  margin-top: 1rem;
  space-y: 0.5rem;
}

.url-display-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 1.5rem;
  gap: 1rem;
}

.save-utm-button {
  flex-shrink: 0;
}

.button-content {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.button-icon {
  font-size: 1rem;
}

.saved-message {
  padding: 0.75rem;
  background-color: #d1fae5;
  border: 1px solid #059669;
  border-radius: 0.5rem;
  margin-bottom: 1rem;
}

.flex-row {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.success-icon {
  font-size: 1rem;
}

.urls-container {
  space-y: 1rem;
}

.url-section {
  padding: 1rem;
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  background-color: #f9fafb;
}

.url-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 0.5rem;
}

.url-title {
  font-size: 1rem;
  font-weight: 600;
  margin: 0;
}

.url-content {
  font-family: monospace;
  font-size: 0.875rem;
  padding: 0.5rem;
  background-color: #ffffff;
  border: 1px solid #d1d5db;
  border-radius: 0.25rem;
  word-break: break-all;
  min-height: 2rem;
  display: flex;
  align-items: center;
}

.card-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 1.5rem;
  gap: 1rem;
}

.utm-params {
  display: grid;
  gap: 1rem;
  grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
}

.param-group {
  padding: 1rem;
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  background-color: #f9fafb;
}

.param-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 0.5rem;
}

.param-label {
  font-weight: 600;
  font-family: monospace;
}

.toggle-button {
  font-size: 0.75rem;
}

.param-input,
.param-select {
  width: 100%;
}

.custom-params {
  margin-top: 1rem;
}

.params-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.param-limit {
  font-size: 0.875rem;
}

.param-row {
  display: grid;
  grid-template-columns: 1fr 1fr auto;
  gap: 0.5rem;
  align-items: center;
  margin-bottom: 0.5rem;
}

.param-key-input,
.param-value-input {
  width: 100%;
}

.delete-button {
  padding: 0.5rem;
}

.utm-warning {
  padding: 0.75rem;
  background-color: #fef3c7;
  border: 1px solid #f59e0b;
  border-radius: 0.5rem;
  margin: 1rem 0;
}

.stored-utms {
  margin-top: 1rem;
  space-y: 1rem;
}

.utm-item {
  padding: 1rem;
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  background-color: #ffffff;
}

.utm-urls {
  space-y: 0.5rem;
}

.utm-url-row {
  display: grid;
  grid-template-columns: auto 1fr auto;
  gap: 0.5rem;
  align-items: center;
}

.url-label {
  font-weight: 600;
  font-size: 0.875rem;
  white-space: nowrap;
}

.url-code {
  font-family: monospace;
  font-size: 0.75rem;
  padding: 0.25rem 0.5rem;
  background-color: #f3f4f6;
  border: 1px solid #d1d5db;
  border-radius: 0.25rem;
  word-break: break-all;
  overflow: hidden;
}

.url-actions {
  display: flex;
  gap: 0.25rem;
}

.action-button {
  padding: 0.25rem 0.5rem;
  font-size: 0.75rem;
}

.utm-footer {
  margin-top: 0.5rem;
  padding-top: 0.5rem;
  border-top: 1px solid #e5e7eb;
}

.utm-date {
  font-size: 0.75rem;
  color: #6b7280;
}

.no-utms {
  text-align: center;
  padding: 2rem;
  color: #6b7280;
}

.security-warning {
  padding: 2rem;
}

/* Responsive design */
@media (max-width: 768px) {
  .url-display-header {
    flex-direction: column;
    align-items: stretch;
  }
  
  .card-header {
    flex-direction: column;
    align-items: stretch;
  }
  
  .utm-params {
    grid-template-columns: 1fr;
  }
  
  .param-row {
    grid-template-columns: 1fr;
    gap: 0.5rem;
  }
  
  .params-header {
    flex-direction: column;
    align-items: stretch;
  }
  
  .utm-url-row {
    grid-template-columns: 1fr;
    gap: 0.25rem;
  }
  
  .url-actions {
    justify-content: center;
  }
}

/* Utility classes */
.mt-2 { margin-top: 0.5rem; }
.mt-4 { margin-top: 1rem; }
.mt-6 { margin-top: 1.5rem; }
</style>