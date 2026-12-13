import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { resolve } from 'node:path';

// Admin app: bundles its own React (shared with Pro through window.RankCraftSEO).
export default defineConfig({
  plugins: [react({ jsxRuntime: 'classic' })],
  resolve: { alias: { '@': resolve(__dirname, 'src') } },
  css: { preprocessorOptions: { scss: { api: 'modern-compiler', quietDeps: true, silenceDeprecations: ['import', 'global-builtin', 'color-functions', 'slash-div', 'mixed-decls'] } } },
  define: { 'process.env.NODE_ENV': JSON.stringify('production') },
  build: {
    outDir: 'build',
    emptyOutDir: false,
    sourcemap: false,
    cssCodeSplit: false,
    lib: {
      entry: resolve(__dirname, 'src/admin/main.tsx'),
      name: 'RankCraftSEOAdmin',
      formats: ['iife'],
      fileName: () => 'admin.js',
      cssFileName: 'admin',
    },
    rollupOptions: {
      external: ['@wordpress/i18n'],
      output: { globals: { '@wordpress/i18n': 'wp.i18n' } },
    },
  },
});
