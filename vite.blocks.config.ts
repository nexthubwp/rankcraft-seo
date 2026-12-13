import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { resolve } from 'node:path';

// FAQ/HowTo blocks: run in the block editor with WordPress' own React and wp.* globals.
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
      entry: resolve(__dirname, 'src/blocks/main.tsx'),
      name: 'RankCraftSEOBlocks',
      formats: ['iife'],
      fileName: () => 'blocks.js',
      cssFileName: 'blocks',
    },
    rollupOptions: {
      external: ['react', 'react-dom', '@wordpress/i18n'],
      output: {
        globals: { react: 'React', 'react-dom': 'ReactDOM', '@wordpress/i18n': 'wp.i18n' },
      },
    },
  },
});
