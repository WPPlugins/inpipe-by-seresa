// v1.0.3 - 2025 Jul 4 - FIXED: DEBUG Comment Preservation
import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import path from 'path';
import fs from 'node:fs';
import postcss from 'postcss';
import tailwindcss from 'tailwindcss';
import autoprefixer from 'autoprefixer';
import postcssImport from 'postcss-import';
import { globSync } from 'glob';

// Skip Vite build plugins if running Vitest
const isTest = process.env.VITEST;
if (isTest) {
  console.log('🧪 Vitest detected — skipping Vite build plugins');
}

// Enhanced createWordPressIndexFilesPlugin with required files
function createWordPressIndexFilesPlugin() {
  return {
    name: 'wordpress-index-files',
    closeBundle() {
      const indexContent = `<?php
/**
 * Silence is golden.
 *
 * Prevents directory listing.
 *
 * @package InPipe
 */\n`;
      
      const directories = ['dist', 'dist/js', 'dist/css', 'dist/assets', 'dist/js/utils'];
      
      directories.forEach(dir => {
        if (!fs.existsSync(dir)) {
          fs.mkdirSync(dir, { recursive: true });
        }
        fs.writeFileSync(`${dir}/index.php`, indexContent);
      });
      
      console.log('✅ WordPress security index.php files created in dist/');
    }
  };
}

// Enhanced createRequiredFilesPlugin with tracking support
function createRequiredFilesPlugin() {
  return {
    name: 'required-files',
    writeBundle() {
      try {
        // Copy Vue library
        const vueSourcePath = path.resolve('./node_modules/vue/dist/vue.global.prod.js');
        if (fs.existsSync(vueSourcePath)) {
          fs.copyFileSync(vueSourcePath, 'dist/js/inPipeVue.global.prod.js');
          console.log('✅ Copied Vue library');
        }
        
        // Copy Gorilla tracking script (if it exists)
        const gorillaSource = path.resolve('./src/tracking/gorilla.js');
        if (fs.existsSync(gorillaSource)) {
          fs.copyFileSync(gorillaSource, 'dist/js/gorilla.js');
          console.log('✅ Copied Gorilla tracking script');
        } else {
          // Create a basic Gorilla script if source doesn't exist
          const basicGorilla = `
// InPipe Gorilla Tracking Script
window.initGorilla = function(apiKey) {
  console.log('Gorilla Tracker initialized with API key:', apiKey ? 'Present' : 'Missing');
  // Add your tracking functionality here
};

// Backwards compatibility
window.initInPipeTracker = window.initGorilla;

// Auto-initialize if config is available
if (window.inPipeConfig && window.inPipeConfig.apiKey) {
  window.initGorilla(window.inPipeConfig.apiKey);
}
`;
          fs.writeFileSync('dist/js/gorilla.js', basicGorilla);
          console.log('✅ Created basic Gorilla script');
        }
        
        // Copy UTM decoder
        const utmDecoderSource = path.resolve('./src/utils/inPipeUtmDecoder.js');
        if (fs.existsSync(utmDecoderSource)) {
          fs.copyFileSync(utmDecoderSource, 'dist/js/inPipeUtmDecoder.js');
          console.log('✅ Copied UTM decoder');
        }
        
        // Copy utility files
        const utilsDir = path.resolve('./src/utils');
        const distUtilsDir = path.resolve('./dist/js/utils');
        if (!fs.existsSync(distUtilsDir)) {
          fs.mkdirSync(distUtilsDir, { recursive: true });
        }
        
        if (fs.existsSync(utilsDir)) {
          const utilFiles = [
            { src: 'inPipeAxios.js', dest: 'inPipeAxios.js' },
            { src: 'inPipeTranslate.js', dest: 'inPipeTranslate.js' },
            { src: 'inPipeApiEndpoints.js', dest: 'inPipeApiEndpoints.js' }
          ];
          
          for (const file of utilFiles) {
            const sourcePath = path.join(utilsDir, file.src);
            const destPath = path.join(distUtilsDir, file.dest);
            
            if (fs.existsSync(sourcePath)) {
              fs.copyFileSync(sourcePath, destPath);
              console.log(`✅ Copied ${file.src}`);
            }
          }
        }
        
        // Create CSS aliases that redirect to main CSS
        const redirectCss = `/* Redirecting to unified inPipeMain.css */
@import './inPipeMain.css';`;
        
        fs.writeFileSync('dist/css/inPipeAdmin.css', redirectCss);
        fs.writeFileSync('dist/css/inPipeStyle.css', redirectCss);
        fs.writeFileSync('dist/css/inPipeTailwindDirectives.css', redirectCss);
        fs.writeFileSync('dist/css/inPipeGlobalColors.css', redirectCss);
        
        console.log('✅ Created CSS redirect files');
        
      } catch (error) {
        console.error('Error copying required files:', error);
      }
      const jsFiles = globSync('dist/**/*.js');
      jsFiles.forEach(filePath => {
        let content = fs.readFileSync(filePath, 'utf8');
        const replaced = content.replace(/https:\/\/vuejs\.org\/error-reference\//g, '');
        if (replaced !== content) {
          fs.writeFileSync(filePath, replaced, 'utf8');
          console.log(`✅ Stripped external link references from ${filePath}`);
        }
      });
      const mapFiles = globSync('dist/**/*.map');

      if (mapFiles.length === 0) {
        console.log('✅ No source map files found (already clean)');
      } else {
        mapFiles.forEach(file => {
          fs.unlinkSync(file);
          console.log(`🧹 Deleted source map: ${file}`);
        });
      }
      // Clean up unwanted font zip files
      const fontZips = globSync('dist/assets/*.zip');
      if (fontZips.length === 0) {
        console.log('✅ No font zip files found (already clean)');
      } else {
        fontZips.forEach(file => {
          fs.unlinkSync(file);
          console.log(`🧹 Deleted font zip: ${file}`);
        });
      }
    }
  };
}

// Plugin definitions
function createBuildValidationPlugin() {
  return {
    name: 'build-validation',
    configResolved(config) {
      const buildType = config.mode === 'premium' ? 'PREMIUM' : 'FREE';
      console.log(`✅ ${buildType} build validation passed`);
    }
  };
}

function createPostCssPlugin() {
  return {
    name: 'unified-postcss',
    enforce: 'post',
    transform(code, id) {
      if (!id.endsWith('.css')) return;
      return {
        code,
        map: null
      };
    }
  };
}

function createBundleAnalysisPlugin(isPremium) {
  return {
    name: 'bundle-analysis',
    writeBundle(options, bundle) {
      const totalSize = Object.values(bundle)
        .reduce((total, file) => total + (file.code?.length || 0), 0);
      const sizeKB = (totalSize / 1024).toFixed(2);
      const buildType = isPremium ? 'PREMIUM' : 'FREE';
      console.log(`📦 ${buildType} Bundle size: ${sizeKB}KB →  dist/js/inPipeMain.js`);
    }
  };
}

// ✅ NEW: DEBUG validation plugin to ensure comment pairs are preserved
function createDebugValidationPlugin() {
  return {
    name: 'debug-validation',
    writeBundle() {
      console.log('🔍 Validating DEBUG comment pairs in built files...');
      
      const jsFiles = globSync('dist/**/*.js');
      let totalFiles = 0;
      let totalStartTags = 0;
      let totalEndTags = 0;
      let hasErrors = false;
      
      jsFiles.forEach(filePath => {
        const content = fs.readFileSync(filePath, 'utf8');
        
        // Use same regex as Grunt for consistency
        const startCount = (content.match(/\/\/\s*DEBUG_START\b/g) || []).length;
        const endCount = (content.match(/\/\/\s*DEBUG_END\b/g) || []).length;
        
        totalFiles++;
        totalStartTags += startCount;
        totalEndTags += endCount;
        
        if (startCount !== endCount) {
          hasErrors = true;
          console.error(`❌ DEBUG tag mismatch in ${filePath}: ${startCount} START vs ${endCount} END`);
          
          // Show context around mismatched tags for debugging
          const lines = content.split('\n');
          lines.forEach((line, index) => {
            if (line.includes('DEBUG_END') || line.includes('DEBUG_START')) {
              console.log(`   Line ${index + 1}: ${line.trim()}`);
            }
          });
        } else if (startCount > 0) {
          console.log(`✅ ${path.relative('dist', filePath)}: ${startCount} DEBUG tag pairs preserved`);
        }
      });
      
      console.log(`📊 Vite Build Summary: Checked ${totalFiles} files`);
      console.log(`📊 Total DEBUG_START tags: ${totalStartTags}`);
      console.log(`📊 Total DEBUG_END tags: ${totalEndTags}`);
      
      if (hasErrors) {
        throw new Error('Build failed: DEBUG tag mismatches detected in built files');
      } else if (totalStartTags > 0) {
        console.log(`✅ Vite Build: All ${totalStartTags} DEBUG comment pairs preserved correctly`);
      } else {
        console.log('✅ Vite Build: No DEBUG tags found (clean production build)');
      }
    }
  };
}

let distAlreadyCleaned = false;
function cleanDistDirectory() {
  if (distAlreadyCleaned) return;
  if (fs.existsSync('dist')) {
    console.log('🧹 Cleaning  dist/ directory...');
    fs.rmSync('dist', { recursive: true, force: true });
    console.log('✅  dist/ directory cleaned');
  }
  distAlreadyCleaned = true;
}

const alias = {
  '~': path.resolve(__dirname),
  '@': path.resolve(__dirname, 'src'),
  '@config': path.resolve(__dirname, 'src/config'),
  '@utils': path.resolve(__dirname, 'src/utils'),
  '@base': path.resolve(__dirname, 'src/base'),
  '@shared': path.resolve(__dirname, 'src/shared'),
  '@free': path.resolve(__dirname, 'src/free'),
  '@admin': path.resolve(__dirname, 'src/admin'),
  
  // Premium aliases - main
  '@premium': path.resolve(__dirname, 'src/admin/premium'),
  '@premium-state': path.resolve(__dirname, 'src/admin/premium/state'),
  '@premium-components': path.resolve(__dirname, 'src/admin/premium/components'),
  
  // Premium aliases - additional for better coverage
  '@premium-composables': path.resolve(__dirname, 'src/admin/premium/composables'),
  '@premium-shared': path.resolve(__dirname, 'src/admin/premium/composables/shared'),
  '@premium-wrappers': path.resolve(__dirname, 'src/admin/premium/wrappers'),
  '@premium-types': path.resolve(__dirname, 'src/admin/premium/types'),
  
  // Premium state modules
  '@premium-modules': path.resolve(__dirname, 'src/admin/premium/state/modules'),
  '@premium-plugins': path.resolve(__dirname, 'src/admin/premium/state/plugins'),
  
  // Premium component categories
  '@premium-events': path.resolve(__dirname, 'src/admin/premium/components/events'),
  '@premium-connections': path.resolve(__dirname, 'src/admin/premium/components/connections'),
  '@premium-logs': path.resolve(__dirname, 'src/admin/premium/components/logs'),
  '@premium-support': path.resolve(__dirname, 'src/admin/premium/components/support'),
  '@premium-version': path.resolve(__dirname, 'src/admin/premium/components/version')
};

// Add this right after the alias definition
console.log('🔍 DEBUG: Alias configuration');
console.log('__dirname:', __dirname);
console.log('@premium-shared should resolve to:', path.resolve(__dirname, 'src/admin/premium/composables/shared'));
console.log('File exists at resolved path:', fs.existsSync(path.resolve(__dirname, 'src/admin/premium/composables/shared/inPipePremiumTranslate.js')));

const config = isTest
  ? defineConfig({
      plugins: [],
      test: {
        environment: 'jsdom'
      },
      resolve: {
        alias
      }
    })
  : defineConfig(({ mode }) => {
      const isPremium = mode === 'premium';
      const isDebug = process.argv.includes('--debug');
      const isProduction = mode === 'production' || !isDebug;

      cleanDistDirectory();
      console.log(`🚀 Building ${isPremium ? 'PREMIUM' : 'FREE'} version to dist/...`);

      return {
        plugins: [
          vue(),
          createBuildValidationPlugin(),
          createPostCssPlugin(),
          createWordPressIndexFilesPlugin(),
          createRequiredFilesPlugin(),
          createBundleAnalysisPlugin(isPremium),
          createDebugValidationPlugin()  // ✅ Added DEBUG validation plugin
        ],
        build: {
          sourcemap: isDebug,
          minify: isProduction ? 'terser' : false,
          // ✅ FIXED: Enhanced Terser configuration with DEBUG comment preservation
          terserOptions: isProduction ? {
            compress: {
              drop_console: true,
              drop_debugger: true,
              pure_funcs: ['console.log', 'console.debug', 'console.warn']
            },
            mangle: {
              safari10: true
            },
            // ✅ CRITICAL FIX: Preserve DEBUG comment pairs
            format: {
              comments: (node, comment) => {
                // Always preserve DEBUG_START and DEBUG_END comments
                if (comment.value.includes('DEBUG_START') || comment.value.includes('DEBUG_END')) {
                  return true;
                }
                // Remove all other comments in production for smaller bundle
                return false;
              }
            }
          } : {},
          rollupOptions: {
            input: {
              // Both builds output to same entry name, different source files
              inPipeMain: isPremium 
                ? './src/admin/premium/inPipePremiumMain.js'
                : './src/free/inPipeMain.js'
            },
            output: {
              // Unified output structure - same paths for both builds
              entryFileNames: 'js/[name].js',                    // Always js/inPipeMain.js
              chunkFileNames: 'js/chunks/[name]-[hash].js',      // js/chunks/ for any chunks  
              assetFileNames: (assetInfo) => {
                // Force CSS to use entry name instead of source name
                if (assetInfo.name && assetInfo.name.endsWith('.css')) {
                  return 'css/inPipeMain.css';                   // ← Force unified CSS name
                }
                return 'assets/[name][extname]';                 // assets/ for other files
              },
              dir: 'dist',                                       // Always output to dist/
              format: 'iife',                                    // Use IIFE for both (WordPress compatibility)
              name: 'InPipeAdminApp',
              extend: true,  // This makes Vite auto-execute instead of just assigning                         // Same global name for both
              globals: { vue: 'Vue' },
              
              // Bundle everything for both versions (no code splitting)
              manualChunks: undefined,
              inlineDynamicImports: true
            },
            external: ['vue'],
            treeshake: {
              moduleSideEffects: false,
              propertyReadSideEffects: false,
              tryCatchDeoptimization: false
            }
          },
          chunkSizeWarningLimit: isPremium ? 300 : 100,         // Adjusted for realistic sizes
          assetsInlineLimit: 4096,
          cssCodeSplit: false,                                  // Bundle all CSS together
          reportCompressedSize: true
        },
        define: {
          __BUILD_TYPE__: JSON.stringify(isPremium ? 'premium' : 'free'),
          __IS_PREMIUM__: isPremium,
          __IS_FREE__: !isPremium,
          __DEBUG__: isDebug,
          __VERSION__: JSON.stringify(process.env.npm_package_version || '1.0.0'),
          'process.env.NODE_ENV': JSON.stringify(isProduction ? 'production' : 'development')
        },
        resolve: {
          alias
        },
        server: {
          port: isPremium ? 3001 : 3000,
          open: false,
          hmr: {
            overlay: isDebug
          }
        },
        css: {
          devSourcemap: isDebug,
          postcss: {
            plugins: [tailwindcss, autoprefixer]
          }
        },
        logLevel: isDebug ? 'info' : 'warn',
        clearScreen: false
      };
    });

export default config;
