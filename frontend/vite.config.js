import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
  plugins: [vue()],
  server: {
    proxy: {
      // Dev only: mirrors `location /api/` in nginx.conf. Override the target with
      // FLTS_API_PROXY when the api container is published on a port other than 8000.
      '/api': {
        target: process.env.FLTS_API_PROXY || 'http://localhost:8000',
        changeOrigin: true,
        // Laravel may wait for the AI service; nginx allows 620 s for the same reason.
        timeout: 620000,
        proxyTimeout: 620000,
      },
    },
  },
})
