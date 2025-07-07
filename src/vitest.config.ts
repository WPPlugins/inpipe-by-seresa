import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';
import { resolve } from 'path';

export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@config': resolve(__dirname, 'src/admin/@config.js'),
      '@': resolve(__dirname, 'src'),
      '@admin': resolve(__dirname, 'src/admin'),
      '@utils': resolve(__dirname, 'src/utils'),
      '@store': resolve(__dirname, 'src/admin/store'),
      '@premium': resolve(__dirname, 'src/admin/components/premium'),
      '@base': resolve(__dirname, 'src/admin/components/base'),
      '~': resolve(__dirname, '.'),
      // Add alias for components folder
      'components': resolve(__dirname, 'src/admin/components'),
      'utils': resolve(__dirname, 'src/admin/utils'),
      // Add test-specific aliases
      '@test': resolve(__dirname, 'tests'),
      '@test-utils': resolve(__dirname, 'tests/test-utils')
    },
  },
  test: {
    globals: true,
    environment: 'jsdom',
    setupFiles: ['./tests/setup.ts'],
    deps: {
      inline: ['vue-toastification']
    },
    // Fix import resolution for premium tests
    alias: {
      '@admin': resolve(__dirname, 'src/admin'),
      '@utils': resolve(__dirname, 'src/utils'),
      '@store': resolve(__dirname, 'src/admin/store'),
      '@premium': resolve(__dirname, 'src/admin/components/premium'),
      '@base': resolve(__dirname, 'src/admin/components/base')
    }
  },
}); 