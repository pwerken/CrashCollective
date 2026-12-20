import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
  plugins: [vue()],
  build: {
    emptyOutDir: true,
    outDir: 'webroot/assets',
    rollupOptions: {
      input: 'frontend/src/main.ts',
      output: {
        assetFileNames: (assetInfo) =>
          assetInfo.names.some((name) => name.endsWith('.css')) ? 'app.css' : '[name][extname]',
        entryFileNames: 'app.js',
      },
    },
  },
});
